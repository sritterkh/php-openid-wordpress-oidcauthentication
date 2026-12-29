<?php

declare(strict_types=1);

namespace Sritterkh\WordPressOidcAuthentication\Environment;

use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;
use Stringable;
use Throwable;

\defined('ABSPATH') || exit;

/**
 * Writes warnings and errors to the PHP error log when WP_DEBUG_LOG is enabled, and passes every entry to the
 * action "oidcauthentication_log" (level, message, context) for logging plugins.
 *
 * Messages never contain tokens or secrets; placeholders are replaced with scalar context values.
 */
final class Logger extends AbstractLogger
{
    private const LOGGED_LEVELS = [LogLevel::EMERGENCY, LogLevel::ALERT, LogLevel::CRITICAL, LogLevel::ERROR, LogLevel::WARNING, LogLevel::NOTICE];

    /**
     * @param array<array-key, mixed> $context
     */
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $level = \is_string($level) ? $level : LogLevel::INFO;
        $message = self::interpolate((string) $message, $context);

        do_action('oidcauthentication_log', $level, $message, $context);

        if (\defined('WP_DEBUG_LOG') && WP_DEBUG_LOG && \in_array($level, self::LOGGED_LEVELS, true)) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log(\sprintf('[oidcauthentication] %s: %s', $level, $message));
        }
    }

    /**
     * @param array<array-key, mixed> $context
     */
    private static function interpolate(string $message, array $context): string
    {
        $replacements = [];
        foreach ($context as $key => $value) {
            if ($value instanceof Throwable) {
                $replacements['{' . $key . '}'] = $value::class;
            } elseif (\is_scalar($value) || $value instanceof Stringable) {
                $replacements['{' . $key . '}'] = (string) $value;
            }
        }

        return strtr($message, $replacements);
    }
}
