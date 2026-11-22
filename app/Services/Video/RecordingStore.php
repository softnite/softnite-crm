<?php

namespace App\Services\Video;

use App\Models\VideoCall;
use Illuminate\Support\Facades\Storage;

/**
 * Where video call recordings live.
 *   While the call runs: pieces are added to one file on this server (disk "local").
 *   After the call: moveToCloud() copies it to Cloudflare R2 (disk "r2") and deletes the local copy.
 *   After crm.video.keep_days (15): delete() removes it from wherever it is.
 * If R2 is not set up (.env R2_BUCKET empty) recordings simply stay on this server.
 */
class RecordingStore
{
    /** Finished recordings wait at least this long before moving (gives the last piece time to arrive). */
    public const SETTLE_SECONDS = 20;

    public function moveToCloud(VideoCall $call): bool
    {
        $target = config('crm.video.disk');
        if ($target === 'local' || $call->recording_disk !== 'local' || ! $call->recording_path) {
            return false;
        }
        $local = Storage::disk('local');
        if (! $local->exists($call->recording_path)) {
            return false;
        }

        $stream = $local->readStream($call->recording_path);
        Storage::disk($target)->writeStream($call->recording_path, $stream, ['ContentType' => 'video/webm']);
        if (is_resource($stream)) {
            fclose($stream);
        }
        $call->update(['recording_disk' => $target]);
        $local->delete($call->recording_path);

        return true;
    }

    public function exists(VideoCall $call): bool
    {
        if (! $call->recording_path) {
            return false;
        }

        return $call->recording_disk === 'local' ? Storage::disk('local')->exists($call->recording_path) : true;
    }

    /** A link the browser can play: a 30-minute signed R2 link, or null for a local file (the app streams it). */
    public function cloudLink(VideoCall $call): ?string
    {
        return $call->recording_disk === 'local'
            ? null
            : Storage::disk($call->recording_disk)->temporaryUrl($call->recording_path, now()->addMinutes(30));
    }

    public function delete(VideoCall $call): void
    {
        if ($call->recording_path) {
            Storage::disk($call->recording_disk)->delete($call->recording_path);
        }
        $call->update(['recording_path' => null]);
    }
}
