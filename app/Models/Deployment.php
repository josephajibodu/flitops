<?php

namespace App\Models;

use App\Enums\DeploymentStatus;
use Database\Factories\DeploymentFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Deployment extends Model
{
    /** @use HasFactory<DeploymentFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
        'site_id',
        'user_id',
        'commit_hash',
        'commit_message',
        'commit_author',
        'status',
        'started_at',
        'finished_at',
        'duration_seconds',
        'triggered_by',
        'release_path',
        'rollback_of_deployment_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DeploymentStatus::class,
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'duration_seconds' => 'integer',
        ];
    }

    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(DeploymentLog::class);
    }

    public function rollbackOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'rollback_of_deployment_id');
    }

    /**
     * @return HasMany<Deployment, $this>
     */
    public function rollbacks(): HasMany
    {
        return $this->hasMany(self::class, 'rollback_of_deployment_id');
    }

    /**
     * The columns to save for a commit: its message cut to the first line,
     * as `git log --format=%s` gives it, and to fit the 255-character column.
     * Str::limit() adds "..." after the cut, so the cut is 252 characters.
     *
     * @param  array{hash: string, message: string, author: ?string}  $commit
     * @return array{commit_hash: string, commit_message: string, commit_author: ?string}
     */
    public static function commitAttributes(array $commit): array
    {
        return [
            'commit_hash' => $commit['hash'],
            'commit_message' => Str::limit(Str::before(trim($commit['message']), "\n"), 252),
            'commit_author' => $commit['author'] ?: null,
        ];
    }

    /**
     * The release folder name this deployment's code lives in under the
     * site's releases/ directory. Explicit for rollbacks (which reuse an
     * older release instead of creating one); defaults to this deployment's
     * own ulid for normal deploys.
     */
    public function releaseFolderName(): string
    {
        return $this->release_path ?? $this->ulid;
    }
}
