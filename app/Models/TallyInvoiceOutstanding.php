<?php

namespace App\Models;

use App\Traits\TenantConnectionTrait;
use Illuminate\Database\Eloquent\Model;

class TallyInvoiceOutstanding extends Model
{
    use TenantConnectionTrait;

    protected $fillable = [
        'master_id', 'sr_no', 'financial_year', 'invoice_date', 'invoice_no', 'party_name', 'bill_type',
        'bill_amount', 'credit_amount', 'pending_amount', 'due_on', 'overdue_by', 'raw_payload',
    ];

    protected $casts = [
        'invoice_date' => 'date',
        'due_on' => 'date',
        'bill_amount' => 'decimal:2',
        'credit_amount' => 'decimal:2',
        'pending_amount' => 'decimal:2',
        'overdue_by' => 'integer',
        'raw_payload' => 'array',
    ];
}
