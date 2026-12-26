<?php

namespace App\Http\Requests\Tally;

class InvoiceOutstandingRequest extends TallyFormRequest
{
    public function rules(): array
    {
        $amount = ['required', 'numeric', 'regex:/\A-?[0-9]{1,13}(?:\.[0-9]{1,2})?\z/'];

        return [
            'Data' => ['required', 'array', 'min:1'],
            'Data.*' => ['required', 'array:master_id,sr_no,financial_year,invoice_date,invoice_no,party_name,bill_type,bill_amount,credit_amount,pending_amount,due_on,overdue_by'],
            'Data.*.master_id' => ['nullable', 'string', 'max:255'],
            'Data.*.sr_no' => ['nullable', 'string', 'max:255'],
            'Data.*.financial_year' => ['required', 'string', 'max:20'],
            'Data.*.invoice_date' => ['required', 'date_format:Y-m-d', 'regex:/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}\z/'],
            'Data.*.invoice_no' => ['required', 'string', 'max:255'],
            'Data.*.party_name' => ['required', 'string', 'max:255'],
            'Data.*.bill_type' => ['required', 'string', 'max:100'],
            'Data.*.bill_amount' => $amount,
            'Data.*.credit_amount' => $amount,
            'Data.*.pending_amount' => $amount,
            'Data.*.due_on' => ['nullable', 'date_format:Y-m-d', 'regex:/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}\z/'],
            'Data.*.overdue_by' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
        ];
    }
}
