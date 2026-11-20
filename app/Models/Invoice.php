<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Invoice extends Model
{
    use HasFactory;

    protected $fillable = [
        'uuid',
        'ref',
        'project_id',
        'title',
        'amount',
        'paid_amount',
        'status',
        'issued_at',
        'description',
        'notes',
        'task_refs',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'status' => InvoiceStatus::class,
            'issued_at' => 'date',
            'task_refs' => 'array',
        ];
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function (Invoice $invoice) {
            $invoice->uuid ??= (string) Str::uuid();
            // human reference (#1000, #1001, ...) derived from the current max.
            $invoice->ref ??= (string) ((int) (static::max('ref') ?? 999) + 1);
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    // ------------------------------------------------------------------------------
    // RELATIONS
    // ------------------------------------------------------------------------------

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(InvoicePayment::class);
    }

    // ------------------------------------------------------------------------------
    // METHODS
    // ------------------------------------------------------------------------------

    // recompute the cached paid_amount from payments. by default the status is
    // re-derived from the amounts (used when payments change); pass false to keep a
    // manually chosen status (used when an admin overrides it on the form).
    public function recalc(bool $deriveStatus = true): void
    {
        $this->paid_amount = $this->payments()->sum('amount');

        if ($deriveStatus && $this->status !== InvoiceStatus::Cancelled) {
            $this->status = $this->deriveStatus();
        }

        $this->saveQuietly();
    }

    private function deriveStatus(): InvoiceStatus
    {
        if ((float) $this->paid_amount <= 0) {
            return InvoiceStatus::Pending;
        }

        if ((float) $this->paid_amount < (float) $this->amount) {
            return InvoiceStatus::Partial;
        }

        return InvoiceStatus::Paid;
    }
}
