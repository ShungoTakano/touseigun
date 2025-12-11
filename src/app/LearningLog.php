<?php
// src/app/LearningLog.php

namespace App;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LearningLog extends Model
{
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'learning_logs';
    protected $casts = [
        'details' => 'array',
    ];
    /**
     * The attributes that are mass assignable.
     * (※ $fillable は create() を使う場合に必要ですが、
     * 今回は $log->save() を使っているので無くても動作します)
     */
    protected $fillable = [
        'session_id',
        'action',
        'details',
        'created_at',
        'updated_at',
    ];

    /**
     * The attributes that should be cast.
     * (details カラム を自動的に array ⇔ JSON 変換します)
     */
}
