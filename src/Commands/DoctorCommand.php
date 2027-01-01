<?php

namespace Ashraful19\LaravelMailbridge\Commands;

use Ashraful19\LaravelMailbridge\Support\ProviderCatalog;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;

final class DoctorCommand extends Command
{
    protected $signature = 'mailbridge:doctor';

    protected $description = 'Check Mailbridge configuration and provider SDK readiness.';

    public function handle(): int
    {
        $failed = false;
        $runtimeProviders = (array) config('mailbridge.providers', []);
        $providers = ProviderCatalog::all();
        $used = array_filter([
            config('mailbridge.default.transactional'),
            config('mailbridge.default.marketing'),
            ...config('mailbridge.fallbacks.transactional', []),
            ...config('mailbridge.fallbacks.marketing', []),
        ]);

        foreach (array_intersect_key($providers, array_flip($used)) as $name => $metadata) {
            $appConfig = (array) ($runtimeProviders[$name] ?? []);
            $provider = array_replace($metadata, array_diff_key($appConfig, $metadata));
            $sdkPackages = $provider['sdk_packages'] ?? null;
            $sdkPackages = is_array($sdkPackages)
                ? $sdkPackages
                : array_filter([(string) ($provider['sdk'] ?? '') => $provider['version'] ?? null]);

            foreach ($sdkPackages as $sdk => $version) {
                if ($sdk === '') {
                    continue;
                }

                $installed = $this->installedVersion((string) $sdk);

                if ($installed === null) {
                    $failed = true;
                    $this->components->error("{$name}: SDK [{$sdk}] missing. Run: php artisan mailbridge:install {$name}");
                } elseif ($installed !== $version) {
                    $failed = true;
                    $this->components->warn("{$name}: SDK [{$sdk}] version [{$installed}] differs from tested [{$version}].");
                } else {
                    $this->components->info("{$name}: SDK [{$sdk}] {$installed} OK.");
                }
            }

            foreach (['api_key', 'server_token', 'domain', 'server', 'audience_id', 'transactional_api_key'] as $key) {
                if (Arr::exists($provider, $key) && blank($provider[$key])) {
                    $failed = true;
                    $this->components->warn("{$name}: missing {$key}.");
                }
            }

            if ($name === 'sendgrid' && in_array('marketing.campaigns', (array) ($provider['capabilities'] ?? []), true) && blank($provider['marketing_sender_id'] ?? null)) {
                $failed = true;
                $this->components->warn("{$name}: missing marketing_sender_id.");
            }

            if ($name === 'ses') {
                foreach (['key', 'secret', 'region'] as $key) {
                    if (blank($provider[$key] ?? null)) {
                        $failed = true;
                        $this->components->warn("{$name}: missing {$key}.");
                    }
                }
            }

            if ($name === 'mailjet' && blank($provider['secret_key'] ?? null)) {
                $failed = true;
                $this->components->warn("{$name}: missing secret_key.");
            }
        }

        foreach (['transactional', 'marketing'] as $lane) {
            $default = config("mailbridge.default.{$lane}");

            if (! isset($providers[(string) $default])) {
                $failed = true;
                $this->components->error("Default {$lane} provider [{$default}] is not configured.");
            }

            foreach (config("mailbridge.fallbacks.{$lane}", []) as $fallback) {
                if (! isset($providers[(string) $fallback])) {
                    $failed = true;
                    $this->components->error("Fallback {$lane} provider [{$fallback}] is not configured.");
                }
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function installedVersion(string $package): ?string
    {
        if (! class_exists(\Composer\InstalledVersions::class)) {
            return null;
        }

        if (! \Composer\InstalledVersions::isInstalled($package)) {
            return null;
        }

        // Some packages tag releases as "v3.3.0"; the catalog has no "v".
        return ltrim((string) \Composer\InstalledVersions::getPrettyVersion($package), 'v');
    }
}
