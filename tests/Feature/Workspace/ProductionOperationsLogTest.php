<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Monolog\Handler\RotatingFileHandler;

it('writes only the approved fields to a rotating operations log', function () {
    $directory = sys_get_temp_dir().'/workspace-log-test-'.Str::uuid();
    File::makeDirectory($directory, 0700);

    try {
        config(['logging.channels.production-operations.path' => $directory.'/operations.log']);
        $logger = Log::channel('production-operations');
        $logger->error('Synthetic personal details and private URL', [
            'reference' => 'synthetic private reference',
            'exception' => new RuntimeException('synthetic private exception'),
        ]);
        $logger->warning('Synthetic warning');

        $files = File::files($directory);
        expect($files)->toHaveCount(1)
            ->and($files[0]->getFilename())->toMatch('/^operations-\d{4}-\d{2}-\d{2}\.log$/');
        $lines = file($files[0]->getPathname(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        expect($lines)->toHaveCount(1);
        $record = json_decode($lines[0], true, flags: JSON_THROW_ON_ERROR);
        expect(array_keys($record))->toBe(['time', 'level', 'category'])
            ->and($record['level'])->toBe('ERROR')
            ->and($record['category'])->toBe('application_exception')
            ->and($lines[0])->not->toContain('Synthetic', 'synthetic');
        $handler = $logger->getLogger()->getHandlers()[0];
        expect($handler)->toBeInstanceOf(RotatingFileHandler::class)
            ->and(config('logging.channels.production-operations.max_files'))->toBe(14);
        if (DIRECTORY_SEPARATOR === '/') {
            expect(fileperms($files[0]->getPathname()) & 0777)->toBe(0640);
        }
    } finally {
        Log::forgetChannel('production-operations');
        File::deleteDirectory($directory);
    }
});
