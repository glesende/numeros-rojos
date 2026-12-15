<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GovernmentProposal extends Model
{
    protected $table = 'government_proposals';

    protected $fillable = ['area', 'title', 'no_commitments_reason', 'sources', 'order'];

    protected $casts = [
        'sources' => 'array',
    ];

    public function commitments()
    {
        return $this->hasMany(GovernmentCommitment::class)->orderBy('order')->orderBy('id');
    }
}
