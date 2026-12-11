<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Notifications\DatabaseNotification;

class TenantDatabaseNotification extends DatabaseNotification
{
    protected $connection = 'tenant';

    protected $table = 'notifications';
}
