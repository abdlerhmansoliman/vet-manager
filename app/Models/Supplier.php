<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Supplier extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $connection = 'tenant';

    protected $table = 'suppliers';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'name',
        'contact_person',
        'phone',
        'email',
        'address',
        'tax_number',
        'notes',
    ];
}
