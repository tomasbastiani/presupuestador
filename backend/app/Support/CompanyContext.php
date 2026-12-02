<?php

namespace App\Support;

/**
 * Empresa activa de la request. La setea el middleware SetCompanyContext
 * después de autenticar; el global scope la usa para filtrar.
 */
class CompanyContext
{
    private static ?int $companyId = null;

    public static function set(?int $companyId): void
    {
        self::$companyId = $companyId;
    }

    public static function id(): ?int
    {
        return self::$companyId;
    }

    public static function clear(): void
    {
        self::$companyId = null;
    }

    /**
     * Ejecuta un callback con otra empresa activa y restaura la anterior.
     */
    public static function run(?int $companyId, callable $callback): mixed
    {
        $previous = self::$companyId;
        self::$companyId = $companyId;
        try {
            return $callback();
        } finally {
            self::$companyId = $previous;
        }
    }
}
