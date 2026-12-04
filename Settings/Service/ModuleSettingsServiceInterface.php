<?php

declare(strict_types=1);

namespace OxidEsales\MonduPayment\Settings\Service;

interface ModuleSettingsServiceInterface
{
    public function isSandbox(): bool;

    public function isLoggingEnabled(): bool;

    public function getApiToken(): string;

    /**
     * Raw value of a net term setting, e.g. "30,60".
     */
    public function getNetTerms(string $settingName): string;
}
