<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HrShift extends Model
{
    protected $table = 'hr_shifts';

    protected $fillable = ['name', 'start_time', 'end_time', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function employees(): HasMany
    {
        return $this->hasMany(HrEmployee::class, 'shift_id');
    }

    public function label(): string
    {
        return $this->name.($this->start_time ? ' ('.substr((string) $this->start_time, 0, 5).'–'.substr((string) $this->end_time, 0, 5).')' : '');
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true)->orderBy('name');
    }
}
