<?php
/**
 * Blesta version detection.
 *
 * Tries, in order: the BLESTA_VERSION constant, the "Blesta.version" config value,
 * and the "database_version" system setting. Each probe is guarded so a missing
 * one never breaks the page.
 */
class InvoiceExportCompat
{
    /** @var string|null */
    private static $version = null;

    /**
     * @return string The Blesta version, or "0" when it cannot be determined
     */
    public static function version()
    {
        if (self::$version !== null) {
            return self::$version;
        }

        $version = null;
        if (defined('BLESTA_VERSION')) {
            $version = (string) constant('BLESTA_VERSION');
        }

        if (!$version && class_exists('Configure')) {
            $configured = Configure::get('Blesta.version');
            if (is_string($configured) && $configured !== '') {
                $version = $configured;
            }
        }

        if (!$version && class_exists('Loader')) {
            try {
                $holder = new stdClass();
                Loader::loadModels($holder, ['Settings']);
                $setting = $holder->Settings->getSetting('database_version');
                if ($setting && !empty($setting->value)) {
                    $version = (string) $setting->value;
                }
            } catch (Throwable $e) {
                // Leave undetermined
            }
        }

        return self::$version = $version ?: '0';
    }

    /**
     * Whether the admin area uses the Blesta 6 "Paradigm" theme
     * (Bootstrap 5, Bootstrap Icons, no jQuery).
     *
     * @return bool
     */
    public static function isParadigm()
    {
        return self::major() >= 6;
    }

    /**
     * @return int Major version (0 when unknown)
     */
    public static function major()
    {
        return (int) self::version();
    }

    /**
     * Test helper: force a version.
     *
     * @param string|null $version
     */
    public static function setVersion($version)
    {
        self::$version = $version === null ? null : (string) $version;
    }
}
