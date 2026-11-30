<?php

declare(strict_types=1);

/**
 * Minimal OpenEMR / PSR stubs for isolated C3 MHDC credential tests.
 * Not loaded in production.
 */

namespace Psr\Log {
    interface LoggerInterface
    {
        public function emergency($message, array $context = []);
        public function alert($message, array $context = []);
        public function critical($message, array $context = []);
        public function error($message, array $context = []);
        public function warning($message, array $context = []);
        public function notice($message, array $context = []);
        public function info($message, array $context = []);
        public function debug($message, array $context = []);
        public function log($level, $message, array $context = []);
    }
}

namespace OpenEMR\Common\Logging {
    class SystemLogger implements \Psr\Log\LoggerInterface
    {
        /** @var list<array{level:mixed,message:mixed,context:array}> */
        public array $records = [];

        public function emergency($message, array $context = []): void
        {
            $this->log('emergency', $message, $context);
        }

        public function alert($message, array $context = []): void
        {
            $this->log('alert', $message, $context);
        }

        public function critical($message, array $context = []): void
        {
            $this->log('critical', $message, $context);
        }

        public function error($message, array $context = []): void
        {
            $this->log('error', $message, $context);
        }

        public function warning($message, array $context = []): void
        {
            $this->log('warning', $message, $context);
        }

        public function notice($message, array $context = []): void
        {
            $this->log('notice', $message, $context);
        }

        public function info($message, array $context = []): void
        {
            $this->log('info', $message, $context);
        }

        public function debug($message, array $context = []): void
        {
            $this->log('debug', $message, $context);
        }

        public function log($level, $message, array $context = []): void
        {
            $this->records[] = compact('level', 'message', 'context');
        }
    }
}

namespace OpenEMR\Common\Crypto {
    interface CryptoInterface
    {
        public function encryptForDatabase(string $value): string;

        public function decryptFromDatabase(string $value): string;
    }

    class TestCrypto implements CryptoInterface
    {
        public function encryptForDatabase(string $value): string
        {
            return 'enc:' . base64_encode($value);
        }

        public function decryptFromDatabase(string $value): string
        {
            if (str_starts_with($value, 'enc:')) {
                $decoded = base64_decode(substr($value, 4), true);
                return $decoded === false ? '' : $decoded;
            }
            return $value;
        }
    }
}

namespace OpenEMR\BC {
    use OpenEMR\Common\Crypto\CryptoInterface;
    use OpenEMR\Common\Crypto\TestCrypto;

    class ServiceContainer
    {
        private static ?CryptoInterface $crypto = null;

        public static function setCrypto(?CryptoInterface $crypto): void
        {
            self::$crypto = $crypto;
        }

        public static function getCrypto(): CryptoInterface
        {
            return self::$crypto ??= new TestCrypto();
        }
    }
}

namespace OpenEMR\Common\Database {
    class QueryUtils
    {
        /** @var array<string, mixed>|null */
        public static ?array $row = null;

        /** @var list<array{sql:string,binds:array}> */
        public static array $statements = [];

        public static bool $columnExists = true;

        public static function querySingleRow(string $sql, array $binds = []): ?array
        {
            return self::$row;
        }

        public static function sqlStatementThrowException(string $sql, array $binds = []): void
        {
            self::$statements[] = ['sql' => $sql, 'binds' => $binds];

            if (stripos($sql, 'ALTER TABLE') !== false) {
                if (self::$columnExists) {
                    throw new \RuntimeException('Duplicate column name');
                }
                self::$columnExists = true;
                return;
            }

            if (stripos($sql, 'UPDATE') === 0) {
                if (self::$row === null) {
                    self::$row = ['id' => 1];
                }
                if (isset($binds[0]) && stripos($sql, 'mhdc_install_api_key') !== false) {
                    self::$row['mhdc_install_api_key'] = $binds[0];
                    if (count($binds) > 1) {
                        self::$row['id'] = $binds[count($binds) - 1];
                    }
                }
                return;
            }

            if (stripos($sql, 'INSERT') === 0) {
                self::$row = [
                    'id' => 1,
                    'mhdc_install_api_key' => $binds[0] ?? null,
                    'license_status' => $binds[1] ?? 'unconfigured',
                ];
            }
        }

        public static function reset(): void
        {
            self::$row = null;
            self::$statements = [];
            self::$columnExists = true;
        }
    }
}
