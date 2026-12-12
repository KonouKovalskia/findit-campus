<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class StatusLog extends Model
{
    protected $fillable = ['kind', 'ref_id', 'from', 'to', 'user_id', 'reason'];

    public static function record(string $kind, int $refId, ?string $from, string $to, ?int $userId, ?string $reason = null): self
    {
        return static::create([
            'kind' => $kind,
            'ref_id' => $refId,
            'from' => $from,
            'to' => $to,
            'user_id' => $userId,
            'reason' => $reason,
        ]);
    }

    public static function track(Model $model, string $kind): void
    {
        if ($model->wasRecentlyCreated || $model->wasChanged('status')) {
            static::record($kind, $model->id, $model->wasRecentlyCreated ? null : $model->getOriginal('status'), $model->status, Auth::id(), $model->statusReason);
            $model->statusReason = null;
        }
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
