<?php

use Illuminate\Support\Facades\Schema;

it('indexes the default register, portfolio, task, support and enquiry list predicates and ordering', function () {
    $expected = [
        'delivery_records' => ['delivery_register_kind_order_idx' => ['project_id', 'kind', 'updated_at', 'id']],
        'projects' => ['projects_org_stage_order_idx' => ['organization_id', 'stage', 'id']],
        'tasks' => [
            'tasks_project_owner_order_idx' => ['organization_id', 'project_id', 'assignee_id', 'id'],
            'tasks_project_sprint_order_idx' => ['organization_id', 'project_id', 'sprint_id', 'id'],
        ],
        'tickets' => [
            'tickets_org_created_order_idx' => ['organization_id', 'created_at', 'id'],
            'tickets_org_updated_order_idx' => ['organization_id', 'updated_at'],
        ],
        'enquiries' => ['enquiries_org_status_received_idx' => ['organization_id', 'status', 'received_at', 'id']],
    ];
    foreach ($expected as $table => $indexes) {
        $actual = collect(Schema::getIndexes($table))->keyBy('name');
        foreach ($indexes as $name => $columns) {
            expect($actual->get($name)['columns'] ?? null)->toBe($columns);
        }
    }
});
