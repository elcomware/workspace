<?php

/*
 * Default reference numbering for every organisation that has not set its own.
 * Tokens: {SEQ:n} number, {YYYY} {YY} year, {MM} month, {FY} fiscal year, {ENTITY} entity code, {SCOPE} caller scope.
 * 'source' says where finished references are stored, so counters can continue after them.
 * 'reset' is never, yearly, monthly or fiscal_year. 'per_entity' types may be overridden for one legal entity.
 */

return [
    'types' => [
        'client' => [
            'label' => 'Client',
            'pattern' => 'CL-{SEQ:4}',
            'reset' => 'never',
            'per_entity' => false,
            'scope_label' => null,
            'source' => ['table' => 'accounts', 'column' => 'client_number', 'date' => 'created_at', 'backfill' => true],
        ],
        'supplier' => [
            'label' => 'Supplier',
            'pattern' => 'SU-{SEQ:4}',
            'reset' => 'never',
            'per_entity' => false,
            'scope_label' => null,
        ],
        'employee' => [
            'label' => 'Employee',
            'pattern' => 'EMP-{SEQ:4}',
            'reset' => 'never',
            'per_entity' => false,
            'scope_label' => null,
            'source' => ['table' => 'employees', 'column' => 'staff_no', 'date' => 'hired_on', 'backfill' => false],
        ],
        'project' => [
            'label' => 'Project',
            'pattern' => '{SCOPE}-{SEQ:2}',
            'reset' => 'never',
            'per_entity' => false,
            'scope_label' => 'Client short code',
            'source' => ['table' => 'projects', 'column' => 'code', 'date' => 'created_at', 'backfill' => false],
        ],
        'proposal' => [
            'label' => 'Proposal',
            'pattern' => 'PRO-{YYYY}-{SEQ:4}',
            'reset' => 'yearly',
            'per_entity' => false,
            'scope_label' => null,
            'source' => ['table' => 'proposals', 'column' => 'reference', 'date' => 'created_at', 'backfill' => false],
        ],
        'contract' => [
            'label' => 'Contract',
            'pattern' => 'CTR-{YYYY}-{SEQ:4}',
            'reset' => 'yearly',
            'per_entity' => false,
            'scope_label' => null,
            'source' => ['table' => 'contracts', 'column' => 'reference', 'date' => 'created_at', 'backfill' => false],
        ],
        'invoice' => [
            'label' => 'Invoice',
            'pattern' => 'INV-{YYYY}-{SEQ:5}',
            'reset' => 'yearly',
            'per_entity' => true,
            'scope_label' => null,
            'source' => ['table' => 'invoices', 'column' => 'reference', 'date' => 'issued_on', 'backfill' => false],
        ],
        'credit_note' => [
            'label' => 'Credit note',
            'pattern' => 'CN-{YYYY}-{SEQ:4}',
            'reset' => 'yearly',
            'per_entity' => true,
            'scope_label' => null,
        ],
        'receipt' => [
            'label' => 'Receipt',
            'pattern' => 'RCT-{YYYY}-{SEQ:5}',
            'reset' => 'yearly',
            'per_entity' => true,
            'scope_label' => null,
            'source' => ['table' => 'payments', 'column' => 'reference', 'date' => 'paid_on', 'backfill' => false],
        ],
        'supplier_bill' => [
            'label' => 'Supplier bill (internal number)',
            'pattern' => 'BILL-{YYYY}-{SEQ:5}',
            'reset' => 'yearly',
            'per_entity' => true,
            'scope_label' => null,
        ],
        'purchase_order' => [
            'label' => 'Purchase order',
            'pattern' => 'PO-{YYYY}-{SEQ:4}',
            'reset' => 'yearly',
            'per_entity' => true,
            'scope_label' => null,
            'source' => ['table' => 'purchase_orders', 'column' => 'reference', 'date' => 'created_at', 'backfill' => false],
        ],
        'expense_claim' => [
            'label' => 'Expense claim',
            'pattern' => 'EXP-{YYYY}-{SEQ:4}',
            'reset' => 'yearly',
            'per_entity' => true,
            'scope_label' => null,
        ],
        'journal_entry' => [
            'label' => 'Journal entry',
            'pattern' => '{SCOPE}-{FY}-{SEQ:5}',
            'reset' => 'fiscal_year',
            'per_entity' => true,
            'scope_label' => 'Journal code',
            'source' => ['table' => 'journal_entries', 'column' => 'reference', 'date' => 'transaction_date', 'backfill' => false],
        ],
        'payslip' => [
            'label' => 'Payslip',
            'pattern' => 'PAY-{YYYY}{MM}-{SEQ:4}',
            'reset' => 'monthly',
            'per_entity' => true,
            'scope_label' => null,
            'source' => ['table' => 'payslips', 'column' => 'reference', 'date' => 'created_at', 'backfill' => true],
        ],
        'pay_run' => [
            'label' => 'Pay run',
            'pattern' => 'RUN-{YYYY}{MM}-{SEQ:2}',
            'reset' => 'monthly',
            'per_entity' => true,
            'scope_label' => null,
            'source' => ['table' => 'pay_runs', 'column' => 'reference', 'date' => 'starts', 'backfill' => true],
        ],
        'fixed_asset' => [
            'label' => 'Fixed asset',
            'pattern' => 'FA-{SEQ:4}',
            'reset' => 'never',
            'per_entity' => true,
            'scope_label' => null,
        ],
        'support_ticket' => [
            'label' => 'Support request',
            'pattern' => 'SUP-{SEQ:5}',
            'reset' => 'never',
            'per_entity' => false,
            'scope_label' => null,
            'source' => ['table' => 'tickets', 'column' => 'reference', 'date' => 'created_at', 'backfill' => true],
        ],
        'document' => [
            'label' => 'Document or letter',
            'pattern' => 'DOC-{YYYY}-{SEQ:4}',
            'reset' => 'yearly',
            'per_entity' => false,
            'scope_label' => null,
            'source' => ['table' => 'documents', 'column' => 'internal_reference', 'date' => 'created_at', 'backfill' => false],
        ],
    ],
];
