<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GovernmentCommitment extends Model
{
    public const KINDS = ['commitment', 'goal'];
    public const STATUSES = ['pending', 'fulfilled', 'unfulfilled'];

    protected $table = 'government_commitments';

    protected $fillable = [
        'government_proposal_id', 'kind', 'description', 'metric_value', 'metric_unit', 'deadline', 'due_date',
        'status', 'status_date', 'status_note', 'evidence_links', 'order',
    ];

    protected $casts = [
        'metric_value'   => 'float',
        'due_date'       => 'date:Y-m-d',
        'status_date'    => 'date:Y-m-d',
        'evidence_links' => 'array',
    ];

    public function proposal()
    {
        return $this->belongsTo(GovernmentProposal::class, 'government_proposal_id');
    }
}
