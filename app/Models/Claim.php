<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Claim extends Model
{
    public const STATUSES = [
        'pending' => 'Menunggu',
        'approved' => 'Disetujui',
        'rejected' => 'Ditolak',
        'cancelled' => 'Dibatalkan',
        'returned' => 'Diserahkan',
    ];

    public const AUTO_REJECT_NOTE = 'Barang ini sudah disetujui penemu untuk pengklaim lain.';

    protected $attributes = [
        'status' => 'pending',
    ];

    protected $fillable = [
        'report_id', 'user_id', 'lost_report_id', 'secret_answer', 'proof', 'proof_photo', 'status',
        'admin_note', 'auto_rejected', 'reviewed_by', 'reviewed_at', 'finder_confirmed_at', 'claimant_confirmed_at', 'returned_at',
    ];

    public ?string $statusReason = null;

    protected static function booted(): void
    {
        static::saved(fn (Claim $claim) => StatusLog::track($claim, 'claim'));
    }

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
            'auto_rejected' => 'boolean',
            'finder_confirmed_at' => 'datetime',
            'claimant_confirmed_at' => 'datetime',
            'returned_at' => 'datetime',
        ];
    }

    public function report()
    {
        return $this->belongsTo(Report::class);
    }

    // Pengguna yang mengajukan klaim
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function lostReport()
    {
        return $this->belongsTo(Report::class, 'lost_report_id');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function messages()
    {
        return $this->hasMany(Message::class);
    }

    public function getProofPhotoUrlAttribute(): ?string
    {
        return $this->proof_photo ? route('claims.proofPhoto', $this) : null;
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function blocksReclaim(): bool
    {
        return $this->status === 'rejected' && ! $this->auto_rejected;
    }

    public function isActive(): bool
    {
        return in_array($this->status, ['pending', 'approved']);
    }

    // Chat terbuka setelah klaim disetujui
    public function chatOpen(): bool
    {
        return in_array($this->status, ['approved', 'returned']);
    }

    // Penemu (pemilik laporan temuan), pengklaim, dan admin boleh melihat klaim
    public function canBeViewedBy(User $user): bool
    {
        return $user->isAdmin()
            || $this->user_id === $user->id
            || $this->report->user_id === $user->id;
    }
}
