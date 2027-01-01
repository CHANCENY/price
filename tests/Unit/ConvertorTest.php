<?php

namespace Simp\Price\Tests\Unit;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Simp\Price\Exception\QuoteCurrencyForExchangeNotSupportedException;
use Simp\Price\lib\Convertor;

final class ConvertorTest extends TestCase
{
    private array $originalRates;
    private Convertor $convertor;

    protected function setUp(): void
    {
        $this->originalRates = Convertor::$exchange_rates;
        Convertor::$exchange_rates = [
            'EUR' => ['date' => '2026-10-28', 'base' => 'USD', 'quote' => 'EUR', 'rate' => 0.9],
        ];

        $reflection = new ReflectionClass(Convertor::class);
        $this->convertor = $reflection->newInstanceWithoutConstructor();
    }

    protected function tearDown(): void
    {
        Convertor::$exchange_rates = $this->originalRates;
    }

    public function testConvertsAmountUsingTheAvailableRate(): void
    {
        self::assertSame(9.0, $this->convertor->convert(10.0, 'EUR'));
    }

    public function testGetsRateAndFullRateEntry(): void
    {
        self::assertSame(0.9, $this->convertor->getRate('EUR'));
        self::assertSame(Convertor::$exchange_rates['EUR'], $this->convertor->getExchangeRate('EUR'));
    }

    public function testGetsRateDateAndCurrencyCodes(): void
    {
        self::assertSame('2026-10-28', $this->convertor->getPublishDate('EUR'));
        self::assertSame('USD', $this->convertor->getBaseCurrency('EUR'));
        self::assertSame('EUR', $this->convertor->getQouteCurrency('EUR'));
    }

    public function testGetsEmptyArrayForUnavailableRateEntry(): void
    {
        self::assertSame([], $this->convertor->getExchangeRate('XXX'));
    }

    public function testConvertThrowsForUnavailableQuoteCurrency(): void
    {
        $this->expectException(QuoteCurrencyForExchangeNotSupportedException::class);
        $this->expectExceptionCode(1009);

        $this->convertor->convert(10.0, 'XXX');
    }

    public function testGetRateThrowsForUnavailableQuoteCurrency(): void
    {
        $this->expectException(QuoteCurrencyForExchangeNotSupportedException::class);
        $this->expectExceptionCode(1009);

        $this->convertor->getRate('XXX');
    }

    public function testCallableLoadsExchangeRatesForBaseCurrency(): void
    {
        $receivedBase = null;
        $giver = function (string $base) use (&$receivedBase): array {
            $receivedBase = $base;
            return [
                ['date' => '2026-10-28', 'base' => 'EUR', 'quote' => 'USD', 'rate' => 1.1],
                ['date' => '2026-10-28', 'base' => 'EUR', 'quote' => 'GBP', 'rate' => 0.85],
            ];
        };

        $convertor = new Convertor('EUR', $giver);

        self::assertSame('EUR', $receivedBase);
        self::assertSame(11.0, $convertor->convert(10.0, 'USD'));
        self::assertSame(0.85, $convertor->getRate('GBP'));
        self::assertSame('EUR', $convertor->getBaseCurrency('USD'));
    }

    public function testCallableThrowsForInvalidRateEntry(): void
    {
        $this->expectException(\Exception::class);

        new Convertor('EUR', fn (string $base): array => [
            ['date' => '2026-10-28', 'base' => $base, 'quote' => 'USD'],
        ]);
    }

    public function testCallableReturningNonArrayIsIgnored(): void
    {
        $cachedFile = __DIR__ . '/../../src/rates/[EUR]exchange-ratings.json';
        $hadCache = file_exists($cachedFile);
        $originalCache = $hadCache ? file_get_contents($cachedFile) : null;

        try {
            file_put_contents($cachedFile, json_encode([
                ['date' => '2026-10-28', 'base' => 'EUR', 'quote' => 'CHF', 'rate' => 0.95],
            ]));

            $convertor = new Convertor('EUR', fn (string $base): string => 'not an array');

            self::assertSame(0.95, $convertor->getRate('CHF'));
        } finally {
            if ($hadCache) {
                file_put_contents($cachedFile, $originalCache);
            } else {
                @unlink($cachedFile);
            }
        }
    }
}
