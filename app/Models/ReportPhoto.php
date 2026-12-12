<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReportPhoto extends Model
{
    protected $fillable = ['report_id', 'path', 'thumb', 'position'];

    protected $attributes = [
        'position' => 0,
    ];

    public function report()
    {
        return $this->belongsTo(Report::class);
    }

    public function getUrlAttribute(): string
    {
        return asset('storage/'.$this->path);
    }

    public function getThumbUrlAttribute(): string
    {
        return asset('storage/'.$this->thumb);
    }
}
