<?php

namespace App\Services;

use App\Models\Technician;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Schema;

class FundiMatchingService
{
    public function __construct(private readonly AppSettingsService $settings) {}

    /**
     * @return Collection<int, Technician>
     */
    public function match(int $serviceId, float $latitude, float $longitude, array $options = []): Collection
    {
        $urgency = strtoupper((string) ($options['urgency'] ?? 'NORMAL'));
        $limit = max(1, min((int) ($options['limit'] ?? 20), 50));
        $customerId = isset($options['customer_id']) ? (int) $options['customer_id'] : null;

        foreach ($this->radiusSteps((float) ($options['radius_km'] ?? 0)) as $radiusKm) {
            $matches = $this->queryWithinRadius(
                serviceId: $serviceId,
                latitude: $latitude,
                longitude: $longitude,
                radiusKm: $radiusKm,
                urgent: $urgency === 'URGENT',
                customerId: $customerId,
                limit: $limit,
            );

            if ($matches->isNotEmpty()) {
                return $matches;
            }
        }

        return new Collection;
    }

    /**
     * @return Collection<int, Technician>
     */
    private function queryWithinRadius(
        int $serviceId,
        float $latitude,
        float $longitude,
        float $radiusKm,
        bool $urgent,
        ?int $customerId,
        int $limit,
    ): Collection {
        $latDelta = $radiusKm / 111.32;
        $lonKm = max(abs(cos(deg2rad($latitude)) * 111.32), 1.0);
        $lonDelta = $radiusKm / $lonKm;

        $latExpr = '(COALESCE(technicians.current_latitude, technicians.latitude, technicians.base_latitude) + 0.0)';
        $lonExpr = '(COALESCE(technicians.current_longitude, technicians.longitude, technicians.base_longitude) + 0.0)';
        $distanceScore = "((({$latExpr} - ?) * 111.32) * (({$latExpr} - ?) * 111.32)) + ((({$lonExpr} - ?) * ?) * (({$lonExpr} - ?) * ?))";
        $distanceBindings = [$latitude, $latitude, $longitude, $lonKm, $longitude, $lonKm];

        $query = Technician::query()
            ->select('technicians.*')
            ->selectRaw("{$distanceScore} as distance_score", $distanceBindings)
            ->join('fundi_services', 'fundi_services.technician_id', '=', 'technicians.id')
            ->where('fundi_services.service_id', $serviceId)
            ->where('fundi_services.status', 'active')
            ->whereRaw("{$latExpr} BETWEEN (? + 0.0) AND (? + 0.0)", [$latitude - $latDelta, $latitude + $latDelta])
            ->whereRaw("{$lonExpr} BETWEEN (? + 0.0) AND (? + 0.0)", [$longitude - $lonDelta, $longitude + $lonDelta])
            ->whereRaw("{$distanceScore} <= ?", [...$distanceBindings, $radiusKm * $radiusKm])
            ->whereRaw("{$distanceScore} <= (COALESCE(technicians.service_radius_km, ?) * COALESCE(technicians.service_radius_km, ?))", [...$distanceBindings, $this->settings->defaultSearchRadiusKm(), $this->settings->defaultSearchRadiusKm()])
            ->where(function ($query): void {
                $query->whereNull('technicians.registration_review_status')
                    ->orWhere('technicians.registration_review_status', 'approved');
            })
            ->where(function ($query): void {
                $query->whereNull('technicians.verification_status')
                    ->orWhere('technicians.verification_status', 'APPROVED');
            })
            ->where('technicians.client_requests_blocked', false)
            ->where('technicians.available', true)
            ->where(function ($query) use ($urgent): void {
                if ($urgent) {
                    $query->where('technicians.availability_status', 'ONLINE');

                    return;
                }

                $query->whereIn('technicians.availability_status', ['ONLINE', 'AWAY'])
                    ->orWhereNull('technicians.availability_status');
            })
            ->where(function ($query): void {
                $query->whereDoesntHave('user')
                    ->orWhereHas('user', fn ($userQuery) => $userQuery->where('blocked', false));
            });

        if ($customerId && Schema::hasTable('user_blocks')) {
            $query->whereRaw(
                'NOT EXISTS (SELECT 1 FROM user_blocks WHERE blocker_user_id = ? AND blocked_user_id = technicians.user_id)'
                .' AND NOT EXISTS (SELECT 1 FROM user_blocks WHERE blocker_user_id = technicians.user_id AND blocked_user_id = ?)',
                [$customerId, $customerId],
            );
        }

        return $query
            ->orderBy('distance_score')
            ->orderByDesc('technicians.average_rating')
            ->orderByDesc('technicians.completed_jobs_count')
            ->orderByDesc('technicians.last_seen_at')
            ->limit($limit)
            ->get()
            ->each(function (Technician $technician): void {
                $technician->setAttribute('distance_km', round(sqrt(max((float) $technician->getAttribute('distance_score'), 0)), 2));
            });
    }

    /**
     * @return array<int, float>
     */
    private function radiusSteps(float $requestedRadius): array
    {
        $default = $requestedRadius > 0 ? $requestedRadius : $this->settings->defaultSearchRadiusKm();
        $maximum = max($default, $this->settings->maximumSearchRadiusKm());

        return collect([$default, 10.0, 20.0, $maximum])
            ->map(fn (float $radius) => min($radius, $maximum))
            ->filter(fn (float $radius) => $radius > 0)
            ->unique()
            ->values()
            ->all();
    }
}
