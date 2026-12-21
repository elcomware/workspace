<?php

use Modules\Media\Classes\FolderName;

it('keeps multilingual names and counts characters', function () {
    $name = str_repeat('é', 180);
    expect((new FolderName('  '.$name.' '))->value)->toBe($name);
});
it('rejects unsafe or empty folder names', function (string $name) {
    expect(fn () => new FolderName($name))->toThrow(InvalidArgumentException::class);
})->with(['.', '..', '   ', 'a/b', 'a\\b', "a\nb", str_repeat('é', 181)]);
