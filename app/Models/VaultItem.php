<?php

namespace App\Models;

use App\Casts\Base64Binary;
use App\Enums\VaultItemType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class VaultItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'uuid',
        'vault_id',
        'type',
        'name',
        'encrypted_content',
        'content_nonce',
    ];

    protected $hidden = [
        'encrypted_content',
        'content_nonce',
    ];

    protected function casts(): array
    {
        return [
            'type' => VaultItemType::class,
            'encrypted_content' => Base64Binary::class,
            'content_nonce' => Base64Binary::class,
        ];
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function (VaultItem $item) {
            $item->uuid ??= (string) Str::uuid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function vault(): BelongsTo
    {
        return $this->belongsTo(Vault::class);
    }
}
