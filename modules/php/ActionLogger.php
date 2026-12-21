<?php

declare(strict_types=1);

namespace Bga\Games\ThatIsNotAHatGameProject;

class ActionLogger
{
    public const ENABLED = true;

    /**
     * Write a structured test trace entry to the BGA logger (and optionally the public game log).
     *
     * @param object $game Game instance (must expose $bga->logger->log)
     * @param string $action Short action or event identifier (e.g. "draw", "announce_pass")
     * @param array<string, mixed> $context Key-value fields to include in the log line
     * @param bool $alsoNotifyGameLog Set true to also push the [TNH_LOG] line to table notifications
     */
    public static function trace(
        object $game,
        string $action,
        array $context = [],
        bool $alsoNotifyGameLog = false,
    ): void {
        if (!self::ENABLED) {
            return;
        }

        $pairs = [
            'time=' . gmdate('H:i:s'),
            'action=' . self::sanitize($action),
        ];

        foreach ($context as $key => $value) {
            $pairs[] = self::sanitize((string) $key) . '=' . self::formatValue($value);
        }

        $line = '[TNH_LOG] ' . implode(' ', $pairs);

        if (isset($game->bga) && isset($game->bga->logger) && method_exists($game->bga->logger, 'log')) {
            $game->bga->logger->log($line);
        } elseif (method_exists($game, 'dump')) {
            $game->dump('TNH_LOG', $line);
        }

        if (
            $alsoNotifyGameLog
            && isset($game->bga)
            && isset($game->bga->notify)
            && method_exists($game->bga->notify, 'all')
        ) {
            $game->bga->notify->all('tnhDebugLog', '${tnh_log_line}', [
                'tnh_log_line' => $line,
            ]);
        }
    }

    private static function formatValue(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if ($value === null) {
            return 'null';
        }
        if (is_array($value)) {
            $encoded = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            return self::sanitize($encoded === false ? 'array' : $encoded);
        }

        return self::sanitize((string) $value);
    }

    private static function sanitize(string $text): string
    {
        $cleaned = preg_replace('/[\r\n\t]+/', ' ', $text) ?? $text;
        return str_replace(' ', '_', trim($cleaned));
    }
}