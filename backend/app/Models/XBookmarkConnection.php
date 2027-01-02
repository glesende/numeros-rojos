<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** La cuenta de X conectada. Tokens cifrados: se leen y escriben solo con App\Services\XBookmarks\TokenCipher. */
class XBookmarkConnection extends Model
{
    protected $guarded = [];

    protected $hidden = ['access_token', 'refresh_token', 'code_verifier', 'oauth_state'];

    protected $casts = [
        'expires_at'       => 'datetime',
        'oauth_started_at' => 'datetime',
        'baseline_done_at' => 'datetime',
        'alert_sent_at'    => 'datetime',
    ];

    public static function current(): self
    {
        return static::query()->first() ?? static::create(['status' => 'pending_auth']);
    }
}
