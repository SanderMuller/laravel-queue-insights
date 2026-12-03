<?php declare(strict_types=1);

namespace SanderMuller\QueueInsights\Alerts\Detectors;

use Illuminate\Redis\Connections\Connection as RedisConnection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Redis;
use SanderMuller\QueueInsights\Alerts\Issue;
use SanderMuller\QueueInsights\Enums\AlertSeverity;
use SanderMuller\QueueInsights\Support\Config;
use SanderMuller\QueueInsights\Support\KeyPrefix;
use SanderMuller\QueueInsights\Support\ZsetHead;

/**
 * Fires when no recent worker pickups have happened (`wait:{c}:{q}` zset)
 * AND the queue still has depth. Reads the **starts** zset, not a
 * completions zset (none exists per-queue) — `wait:{c}:{q}` is populated by
 * RecordJobProcessing on every successful pickup, so absence of recent
 * entries means workers aren't picking jobs up.
 *
 * With pending tracking on, it also needs the oldest runnable pending job
 * (`pending-zset:{c}:{q}` head) to have waited `idle_seconds`. Without that
 * gate a burst pushed onto a queue that had been idle longer than
 * `idle_seconds` fired on the first snapshot before a worker picked it up:
 * the "no pickups" window was the idle period before the jobs existed.
 * With no pending head (tracking off, or jobs pushed by a producer that
 * doesn't run the listener) the rule keeps the depth + pickups check alone.
 */
final class StalledDetector
{
    public const string RULE = 'stalled';

    public function detect(string $connection, string $canonicalQueue): ?Issue
    {
        if (! $this->ruleEnabled()) {
            return null;
        }

        $redis = $this->redis();

        $depthRaw = $redis->command('get', [
            KeyPrefix::make("live:depth:{$connection}:{$canonicalQueue}"),
        ]);

        $now = Date::now()->getTimestamp();
        $threshold = $now - $this->idleSeconds();

        $recent = $redis->command('zcount', [
            KeyPrefix::make("wait:{$connection}:{$canonicalQueue}"),
            (string) $threshold,
            '+inf',
        ]);

        $pendingHead = null;
        if ($this->usesPendingAge()) {
            $pendingHead = ZsetHead::firstMemberScore($redis->command('zrangebyscore', [
                KeyPrefix::make("pending-zset:{$connection}:{$canonicalQueue}"),
                (string) ($now - $this->pendingRetentionSeconds()),
                (string) $now,
                ['LIMIT' => [0, 1], 'WITHSCORES' => true],
            ]));
        }

        return $this->evaluate($connection, $canonicalQueue, $depthRaw, $recent, $now, $pendingHead);
    }

    /**
     * Build the Issue from preloaded `live:depth` GET + `wait` ZCOUNT
     * results. Callers MUST gate on `ruleEnabled()` before pipelining the
     * reads so disabled queues don't enqueue them.
     *
     * @param  array{0: string, 1: float|int}|null  $pendingHead  oldest runnable `pending-zset` member as [uuid, availableAt]; null skips the wait-age gate
     */
    public function evaluate(string $connection, string $canonicalQueue, mixed $depthRaw, mixed $recent, int $now, ?array $pendingHead = null): ?Issue
    {
        // No live:depth key = snapshot command isn't running; the
        // dashboard-only snapshot_command_dead watchdog covers that.
        if (! is_string($depthRaw) && ! is_numeric($depthRaw)) {
            return null;
        }

        $depth = (int) $depthRaw;
        $minDepth = Config::int('alerts.rules.stalled.min_depth', 1);
        if ($depth < $minDepth) {
            return null;
        }

        if (is_int($recent) && $recent > 0) {
            return null;
        }

        $idleSeconds = $this->idleSeconds();

        // The oldest tracked job is younger than the window: the window's
        // missing pickups predate the work, so nothing has stalled yet.
        if ($pendingHead !== null && $now - (int) $pendingHead[1] < $idleSeconds) {
            return null;
        }

        return new Issue(
            rule: self::RULE,
            severity: $this->severity(),
            connection: $connection,
            queue: $canonicalQueue,
            jobClass: null,
            title: 'Queue stalled',
            description: "No worker pickups on {$connection}:{$canonicalQueue} in {$idleSeconds}s while depth is {$depth}.",
            context: [
                'depth' => $depth,
                'idle_seconds' => $idleSeconds,
                'min_depth' => $minDepth,
            ],
            detectedAt: $now,
        );
    }

    public function ruleEnabled(): bool
    {
        return Config::bool('alerts.rules.stalled.enabled', true);
    }

    public function idleSeconds(): int
    {
        return Config::int('alerts.rules.stalled.idle_seconds', 120);
    }

    /**
     * Whether `pending-zset` is written, so the oldest pending job's age
     * can gate the rule.
     */
    public function usesPendingAge(): bool
    {
        return Config::bool('pending.enabled', true);
    }

    /**
     * Same orphan-excluding lower bound `OldestPendingDetector` uses.
     */
    private function pendingRetentionSeconds(): int
    {
        return Config::int('pending.ttl_seconds', 86400);
    }

    private function severity(): AlertSeverity
    {
        return Config::enum(
            'alerts.rules.stalled.severity',
            AlertSeverity::class,
            AlertSeverity::Critical,
        );
    }

    private function redis(): RedisConnection
    {
        return Redis::connection(Config::string('redis_connection', 'default'));
    }
}
