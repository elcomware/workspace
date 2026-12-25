<?php

namespace Modules\Documents\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class PurgeSignaturePayloads extends Command
{
    protected $signature = 'commerce:purge-signature-payloads';

    protected $description = 'Clear expired or orphaned encrypted signature input while retaining immutable payload identity.';

    public function handle(): int
    {
        if (! Schema::hasTable('document_signature_payloads')) {
            return self::SUCCESS;
        }
        $now = now()->format('Y-m-d H:i:s.u');
        $ids = DB::table('document_signature_payloads')->whereNotNull('private_fields')
            ->where(fn ($q) => $q->where('expires_at', '<=', $now)->orWhereNull('buyer_user_id'))->orderBy('id')->limit(500)->pluck('id');
        $count = DB::table('document_signature_payloads')->whereIn('id', $ids)->whereNotNull('private_fields')
            ->where(fn ($q) => $q->where('expires_at', '<=', $now)->orWhereNull('buyer_user_id'))
            ->update(['private_fields' => null, 'purged_at' => $now]);
        $this->info("Purged {$count} signature payload(s).");

        return self::SUCCESS;
    }
}
