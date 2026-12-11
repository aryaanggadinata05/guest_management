<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Guest extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'is_attended' => 'boolean',
        'wa_sent_at' => 'datetime',
        'welcome_wa_sent_at' => 'datetime',
        'adult_pax' => 'integer',
        'child_pax' => 'integer',
        'parent_guest_id' => 'integer',
    ];

    protected static function boot()
    {
        parent::boot();

        // Otomatis generate QR Code (UUID) hanya untuk Tamu Utama (bukan pendamping)
        static::creating(function (Guest $model): void {
            if (is_null($model->parent_guest_id) && empty($model->qr_code)) {
                $model->qr_code = Str::uuid()->toString();
            }
        });

        // Sinkronkan meja seluruh pendamping saat Tamu Utama dipindahkan mejanya
        static::updated(function (Guest $model): void {
            if ($model->wasChanged('table_id') && is_null($model->parent_guest_id)) {
                $model->companions()->update(['table_id' => $model->table_id]);
            }
        });

        // Kembalikan kuota rencana ke Tamu Utama secara atomik saat baris pendamping dihapus
        static::deleting(function (Guest $model): void {
            if (! $model->isCompanion() || is_null($model->parent_guest_id)) {
                return;
            }

            DB::transaction(function () use ($model): void {
                $parentGuest = self::lockForUpdate()->find($model->parent_guest_id);
                if (! $parentGuest) {
                    return;
                }

                $parentGuest->update([
                    'adult_pax' => (int) $parentGuest->adult_pax + (int) $model->adult_pax,
                    'child_pax' => (int) $parentGuest->child_pax + (int) $model->child_pax,
                ]);
            });
        });
    }

    public function getRouteKeyName(): string
    {
        return 'qr_code';
    }

    public function getRouteKey(): mixed
    {
        return $this->qr_code ?? (string) $this->getKey();
    }

    public function resolveRouteBinding($value, $field = null): ?Model
    {
        if ($field !== null) {
            return $this->where($field, $value)->first();
        }

        $guest = $this->where('qr_code', $value)->first();
        if (! $guest && ctype_digit((string) $value)) {
            return $this->whereNull('qr_code')->where('id', (int) $value)->first();
        }

        return $guest;
    }

    public function parentGuest(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_guest_id');
    }

    public function companions(): HasMany
    {
        return $this->hasMany(self::class, 'parent_guest_id');
    }

    public function isCompanion(): bool
    {
        return ! is_null($this->parent_guest_id);
    }

    public function getEffectiveQrCode(): ?string
    {
        return $this->qr_code ?? $this->parentGuest?->qr_code;
    }

    public function getGenderLabel(): string
    {
        return match ($this->gender) {
            'L' => 'Laki-laki',
            'P' => 'Perempuan',
            default => '-',
        };
    }

    public function getReportDescription(): string
    {
        if ($this->isCompanion()) {
            $base = 'Pendamping dari: '.($this->parentGuest?->name ?? '-');

            return filled($this->notes) ? "{$base} — {$this->notes}" : $base;
        }

        if (filled($this->notes)) {
            return (string) $this->notes;
        }

        $companions = $this->relationLoaded('companions')
            ? $this->companions
            : $this->companions()->get(['id', 'parent_guest_id', 'name']);

        if ($companions->isNotEmpty()) {
            return 'Pendamping: '.$companions->pluck('name')->implode(', ');
        }

        return '-';
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function attendance(): HasOne
    {
        return $this->hasOne(Attendance::class);
    }

    public function table()
    {
        return $this->belongsTo(Table::class);
    }
}
