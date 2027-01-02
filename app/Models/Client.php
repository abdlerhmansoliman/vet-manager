<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ClientType;
use App\Enums\PatientStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Client extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $connection = 'tenant';

    protected $table = 'clients';

    protected $appends = ['phone', 'address'];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'client_type',
        'name',
        'contact_person',
        'phone_primary',
        'phone_secondary',
        'physical_address',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'client_type' => ClientType::class,
        ];
    }

    public function patients(): HasMany
    {
        return $this->hasMany(Patient::class, 'client_id');
    }

    public function activePatients(): HasMany
    {
        return $this->hasMany(Patient::class, 'client_id')->where('status', PatientStatus::Active);
    }

    /**
     * Polymorphic attachments (images and PDF documents) attached to this client.
     */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Image::class, 'imageable');
    }

    public function getPhoneAttribute(): ?string
    {
        return $this->phone_primary;
    }

    public function getAddressAttribute(): ?string
    {
        return $this->physical_address;
    }
}
