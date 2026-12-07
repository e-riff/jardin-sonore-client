<?php

declare(strict_types=1);

namespace App\Application\Mailing;

use DateTimeImmutable;

final readonly class MailingDeliveryEstimateCalculator
{
    /**
     * @param list<DateTimeImmutable> $recentDispatches
     * @param array<string, int>      $pendingByCampaign in dispatch order
     */
    public function estimate(
        DateTimeImmutable $now,
        int $windowLimit,
        int $windowMinutes,
        int $batchSize,
        array $recentDispatches,
        array $pendingByCampaign,
        string $targetCampaignUuid,
    ): ?DateTimeImmutable {
        if (0 >= ($pendingByCampaign[$targetCampaignUuid] ?? 0)) {
            return null;
        }

        $windowLimit = max(1, $windowLimit);
        $windowMinutes = max(1, $windowMinutes);
        $batchSize = max(1, $batchSize);
        $dispatchTimestamps = array_map(static fn (DateTimeImmutable $dispatch): int => $dispatch->getTimestamp(), $recentDispatches);
        $windowSeconds = $windowMinutes * 60;
        $nextCronTimestamp = (int) (floor($now->getTimestamp() / 60) * 60 + 60);
        $deadline = $now->getTimestamp() + 366 * 86400;

        for ($cronTimestamp = $nextCronTimestamp; $cronTimestamp <= $deadline; $cronTimestamp += 60) {
            $dispatchTimestamps = array_values(array_filter(
                $dispatchTimestamps,
                static fn (int $timestamp): bool => $timestamp >= $cronTimestamp - $windowSeconds,
            ));
            $remainingCapacity = max(0, $windowLimit - count($dispatchTimestamps));

            foreach ($pendingByCampaign as $campaignUuid => $pendingCount) {
                if (0 === $remainingCapacity) {
                    break;
                }
                if (0 >= $pendingCount) {
                    continue;
                }

                $waveSize = min($batchSize, $remainingCapacity, $pendingCount);
                $pendingByCampaign[$campaignUuid] -= $waveSize;
                $remainingCapacity -= $waveSize;
                for ($index = 0; $index < $waveSize; ++$index) {
                    $dispatchTimestamps[] = $cronTimestamp;
                }

                if ($campaignUuid === $targetCampaignUuid && 0 === $pendingByCampaign[$campaignUuid]) {
                    return (new DateTimeImmutable("@{$cronTimestamp}"))->setTimezone($now->getTimezone());
                }
            }
        }

        return null;
    }
}
