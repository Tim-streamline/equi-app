<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class HealthEvaluationPhotos
{
    /** Lock the protocols first so an upload cannot add a file behind the pending cascade. */
    public static function pathsForDeletion(Builder $protocols): array
    {
        $ids = $protocols->orderBy('id')->lockForUpdate()->pluck('id');

        return $ids->isEmpty() ? [] : DB::table('protocol_evaluation_photos')->whereIn('protocol_id', $ids)->pluck('path')->all();
    }

    public static function deleteAfterCommit(array $paths): void
    {
        if (! $paths) {
            return;
        }

        DB::afterCommit(function () use ($paths) {
            try {
                if (! Storage::disk('local')->delete($paths)) {
                    throw new \RuntimeException('Could not clean up health evaluation photos.');
                }
            } catch (\Throwable $exception) {
                report($exception);
            }
        });
    }
}
