<?php

declare(strict_types=1);

namespace Wr\Core\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FollowUp extends SyncModel
{
    protected $fillable = ['invoice_id', 'project_id', 'followed_up_on', 'next_follow_up_on', 'note', 'user_id'];

    protected function casts(): array
    {
        return [...parent::casts(), 'followed_up_on' => 'immutable_date', 'next_follow_up_on' => 'immutable_date'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
