<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MailSendCount extends Model
{
    protected $fillable = [
        'date',
        'sent',
    ];

    protected function casts(): array
    {
        return [
            'sent' => 'integer',
        ];
    }
}
