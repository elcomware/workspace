<?php

namespace Modules\Communications\Database\Seeders;

use App\Models\Membership;
use App\Models\Organization;
use App\Support\Seeding\DemoData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Modules\Communications\Models\Conversation;
use Modules\Communications\Models\ConversationMessage;

/** Idempotent shared-inbox demo threads for the elcomware-studio workspace. */
class CommunicationsDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        DemoData::assertAllowed();

        $org = Organization::query()->where('slug', 'elcomware-studio')->first();
        if (! $org instanceof Organization) {
            return;
        }

        $owner = Membership::query()->where('organization_id', $org->id)->where('status', 'active')->orderBy('id')->first();

        $threads = [
            ['School of the Coast', 'Élodie M.', 'email', 'contact0@example.org', 'Brand & identity', 'New', 'We need a bilingual admissions pack and a matching website.', null, 1, [
                ['client', 'We need a bilingual admissions pack and a matching website.', false],
            ]],
            ['Open Canopy Fund', 'Kwame A.', 'email', 'contact1@example.org', 'Digital product', 'Qualified', 'Help applicants follow their grant requests from submission to decision.', 'Book a discovery call', 2, [
                ['client', 'Help applicants follow their grant requests from submission to decision.', true],
                ['team', 'Thanks Kwame. Could we book a short discovery call this week?', true],
            ]],
            ['Elmfield Library', 'Sara N.', 'phone', '+228 90 00 00 02', 'Service design', 'Proposal', 'Redesign our welcome counter for seated visitors and wheelchair users.', 'Share the proposal', 3, [
                ['client', 'Redesign our welcome counter for seated visitors and wheelchair users.', true],
            ]],
            ['Cedar Bridge Academy', 'Yao D.', 'email', 'contact3@example.org', 'Digital product', 'Won', 'Bring applications, interviews and admission decisions into one portal.', null, 4, [
                ['client', 'Bring applications, interviews and admission decisions into one portal.', true],
                ['team', 'The proposal is accepted. Your project space is ready.', true],
            ]],
            ['Mango Arts Centre', 'Aïcha T.', 'whatsapp', '+228 90 00 00 04', 'Brand & identity', 'Contacted', 'Give our three programmes a shared visual identity and signage.', null, 5, [
                ['client', 'Give our three programmes a shared visual identity and signage.', true],
            ]],
            ['Lakeview Clinic', 'Marc L.', 'email', 'contact5@example.org', 'Service design', 'New', 'Review how reception staff hand over between morning and evening shifts.', null, 6, [
                ['client', 'Review how reception staff hand over between morning and evening shifts.', true],
            ]],
        ];

        $base = Carbon::parse('2026-12-18 13:23:00');
        foreach ($threads as [$title, $name, $channel, $contact, $topic, $stage, $summary, $next, $age, $messages]) {
            $start = $base->copy()->subDays($age - 1);
            $conversation = Conversation::query()->firstOrCreate(
                ['organization_id' => $org->id, 'title' => $title, 'contact' => $contact],
                [
                    'contact_name' => $name,
                    'channel' => $channel,
                    'topic' => $topic,
                    'stage' => $stage,
                    'summary' => $summary,
                    'next_action' => $next,
                    'owner_id' => $owner?->id,
                    'last_message_at' => $start,
                ],
            );

            if ($conversation->messages()->exists()) {
                continue;
            }

            foreach ($messages as $i => [$direction, $body, $read]) {
                $at = $start->copy()->addMinutes($i * 45);
                ConversationMessage::query()->create([
                    'organization_id' => $org->id,
                    'conversation_id' => $conversation->id,
                    'direction' => $direction,
                    'body' => $body,
                    'author_id' => $direction === 'team' ? $owner?->id : null,
                    'sent_at' => $at,
                    'read_at' => $read ? $at : null,
                ]);
                $conversation->forceFill(['last_message_at' => $at])->save();
            }
        }
    }
}
