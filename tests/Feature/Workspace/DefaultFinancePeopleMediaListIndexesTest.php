<?php

use Illuminate\Support\Facades\Schema;

it('indexes the ordered finance, employee leave and live media lists', function () {
    $expected = [
        'journal_entries' => [
            'journal_entries_entity_date_order_idx' => ['organization_id', 'legal_entity_id', 'transaction_date', 'id'],
        ],
        'invoices' => [
            'invoices_entity_due_order_idx' => ['organization_id', 'legal_entity_id', 'due_on', 'id'],
        ],
        'leave_requests' => [
            'leave_requests_employee_start_order_idx' => ['organization_id', 'employee_id', 'starts'],
        ],
        'media_items' => [
            'media_items_folder_live_title_order_idx' => ['organization_id', 'library_id', 'folder_id', 'trashed_at', 'title', 'id'],
            'media_items_library_live_updated_order_idx' => ['library_id', 'trashed_at', 'updated_at', 'id'],
        ],
    ];

    foreach ($expected as $table => $indexes) {
        $actual = collect(Schema::getIndexes($table))->keyBy('name');
        foreach ($indexes as $name => $columns) {
            expect($actual->get($name)['columns'] ?? null)->toBe($columns);
        }
    }
});
