<?php

namespace App\Services\Cabinet;

use App\Models\Seller;

/**
 * Session-scoped demo mutations (review replies and resolved alerts).
 *
 * The cabinet fixtures stay read-only in MySQL. Demo actions are kept in the
 * current browser session so they survive refreshes and page transitions.
 */
class CabinetDemoState
{
    private const REVIEW_REPLIES = 'cabinet.demo.review_replies';

    private const RESOLVED_ALERTS = 'cabinet.demo.resolved_alerts';

    /**
     * @return array<string, array{answer: string, answered_at: string}>
     */
    public function reviewReplies(Seller $seller): array
    {
        $all = $this->read(self::REVIEW_REPLIES);
        $replies = $all[$seller->id] ?? [];

        return is_array($replies) ? $replies : [];
    }

    public function saveReviewReply(Seller $seller, string $reviewId, string $answer): void
    {
        $all = $this->read(self::REVIEW_REPLIES);
        $all[$seller->id][$reviewId] = [
            'answer' => $answer,
            'answered_at' => now()->toDateTimeString(),
        ];

        $this->write(self::REVIEW_REPLIES, $all);
    }

    /**
     * @return array<string, string>
     */
    public function resolvedAlerts(Seller $seller): array
    {
        $all = $this->read(self::RESOLVED_ALERTS);
        $resolved = $all[$seller->id] ?? [];

        return is_array($resolved) ? $resolved : [];
    }

    public function resolveAlert(Seller $seller, string $alertId): void
    {
        $all = $this->read(self::RESOLVED_ALERTS);
        $all[$seller->id][$alertId] = now()->toDateTimeString();

        $this->write(self::RESOLVED_ALERTS, $all);
    }

    /**
     * @return array<string, mixed>
     */
    private function read(string $key): array
    {
        try {
            $value = session($key, []);

            return is_array($value) ? $value : [];
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private function write(string $key, array $value): void
    {
        try {
            session([$key => $value]);
        } catch (\Throwable) {
            // Demo-only state is intentionally best effort.
        }
    }
}
