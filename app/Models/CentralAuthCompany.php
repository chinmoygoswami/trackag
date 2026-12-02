<?php

namespace App\Models;

/**
 * Central company metadata for authentication only. Business Company queries
 * continue to use their existing tenant-aware connection selection.
 */
class CentralAuthCompany extends Company
{
    protected $table = 'companies';

    public function getConnectionName()
    {
        return config('tenancy.database.central_connection', 'mysql');
    }
}
