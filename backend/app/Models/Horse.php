<?php

namespace App\Models;

use App\Support\HealthEvaluationPhotos;
use App\Support\LibrarySyncLock;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

#[Fillable([
    'owner_id',
    'name',
    'breed',
    'age',
    'sex',
    'weight_kg',
    'stable',
    'photo_url',
    'status',
    'archived_at',
    'archived_note',
])]
class Horse extends Model
{
    use HasUuids;

    protected function performDeleteOnModel()
    {
        DB::transaction(function () {
            LibrarySyncLock::acquire();
            static::query()->lockForUpdate()->findOrFail($this->id);
            $bookings = $this->intakeBookings()->lockForUpdate()->pluck('id');
            $paths = HealthEvaluationPhotos::pathsForDeletion($this->protocolsForDeletion());
            // Copies on other horses do not cascade with this horse, but depend on its intakes.
            Protocol::query()->where('horse_id', '!=', $this->id)->whereIn('intake_booking_id', $bookings)->delete();
            parent::performDeleteOnModel();
            HealthEvaluationPhotos::deleteAfterCommit($paths);
        });
    }

    /** Includes copies on other horses that use this horse's intake. */
    public function protocolsForDeletion(): Builder
    {
        return Protocol::query()->where('horse_id', $this->id)
            ->orWhereIn('intake_booking_id', $this->intakeBookings()->select('id'));
    }

    protected function casts(): array
    {
        return [
            'laminitis_safety' => 'array',
            'age' => 'integer',
            'weight_kg' => 'integer',
            'archived_at' => 'datetime',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function shares(): HasMany
    {
        return $this->hasMany(HorseShare::class);
    }

    public function stats(): HasMany
    {
        return $this->hasMany(HorseStat::class);
    }

    public function timeline(): HasMany
    {
        return $this->hasMany(TimelineEvent::class);
    }

    public function protocols(): HasMany
    {
        return $this->hasMany(Protocol::class);
    }

    public function activeProtocol(): HasOne
    {
        return $this->hasOne(Protocol::class)->where('status', 'active');
    }

    public function observations(): HasMany
    {
        return $this->hasMany(Observation::class);
    }

    public function scans(): HasMany
    {
        return $this->hasMany(ScanResult::class);
    }

    public function chatSessions(): HasMany
    {
        return $this->hasMany(ChatSession::class);
    }

    public function intakeBookings(): HasMany
    {
        return $this->hasMany(IntakeBooking::class);
    }

    public function supplementIntakes(): HasMany
    {
        return $this->hasMany(ProtocolSupplementIntake::class);
    }

    public function safetyReports(): HasMany
    {
        return $this->hasMany(IntakeSafetyReport::class);
    }
}
