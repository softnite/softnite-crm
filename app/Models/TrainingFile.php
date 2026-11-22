<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * One file of a training, in one language. The file is private (disk "local") and is deleted with the row.
 *
 * @property string $language code of config crm.languages
 * @property string $kind pdf | audio | video
 * @property string $path
 */
class TrainingFile extends Model
{
    /** Kind of each file ending that may be uploaded. */
    public const KINDS = [
        'pdf' => 'pdf',
        'mp3' => 'audio',
        'wav' => 'audio',
        'ogg' => 'audio',
        'm4a' => 'audio',
        'mp4' => 'video',
        'webm' => 'video',
        'mov' => 'video',
    ];

    protected $fillable = ['training_id', 'language', 'kind', 'name', 'path', 'size'];

    protected static function booted(): void
    {
        static::deleted(fn (TrainingFile $file) => Storage::disk('local')->delete($file->path));
    }

    /** @return BelongsTo<Training, $this> */
    public function training(): BelongsTo
    {
        return $this->belongsTo(Training::class);
    }

    public function toListArray(): array
    {
        return [
            'id' => $this->id,
            'language' => $this->language,
            'kind' => $this->kind,
            'name' => $this->name,
            'size_mb' => round($this->size / 1048576, 1),
            'url' => "/training-files/{$this->id}",
        ];
    }
}
