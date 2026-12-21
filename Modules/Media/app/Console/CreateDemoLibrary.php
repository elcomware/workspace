<?php

namespace Modules\Media\Console;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CreateDemoLibrary extends Command
{
    protected $signature = 'media:demo {email}';

    protected $description = 'Provision an isolated practice library for a verified local account';

    public function handle(): int
    {
        $user = User::query()->where('email', $this->argument('email'))->whereNotNull('email_verified_at')->first();
        if (! $user) {
            $this->error('Register and verify this account first.');

            return self::FAILURE;
        }

        $id = DB::transaction(function () use ($user) {
            $org = DB::table('organizations')->insertGetId([
                'name' => 'Practice studio', 'slug' => 'practice-'.Str::uuid(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $member = DB::table('memberships')->insertGetId([
                'organization_id' => $org, 'user_id' => $user->id, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            ]);

            return DB::table('media_libraries')->insertGetId([
                'organization_id' => $org, 'owner_id' => $member, 'code' => 'studio', 'title' => 'Studio library '.$org, 'classification' => 'internal',
            ]);
        });

        $this->info("Open /media/$id as the verified owner.");

        return self::SUCCESS;
    }
}
