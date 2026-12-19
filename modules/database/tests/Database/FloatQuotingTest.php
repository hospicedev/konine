<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Float quoting does not require a database connection.
 */
#[Group('kohana')]
#[Group('kohana.database')]
class Kohana_Database_FloatQuotingTest extends Unittest_TestCase {

	public function test_quote_keeps_zero_point_one_short(): void
	{
		$db = new Database_PDO('unittest_float_quoting', []);

		$this->assertSame('0.1', $db->quote(0.1));
	}

	public static function provider_finite_floats(): array
	{
		return [
			'small' => [0.0000001],
			'fractional' => [1.23456789],
			'negative' => [-1.2345678901234567],
			'large' => [9.876543210123456e100],
			'largest finite' => [PHP_FLOAT_MAX],
			'subnormal' => [5e-324],
		];
	}

	#[DataProvider('provider_finite_floats')]
	public function test_quote_preserves_float_on_round_trip(float $value): void
	{
		$db = new Database_PDO('unittest_float_quoting', []);

		$this->assertSame($value, (float) $db->quote($value));
	}

	public function test_quote_ignores_comma_decimal_locale(): void
	{
		$db = new Database_PDO('unittest_float_quoting', []);
		$previous = setlocale(LC_NUMERIC, '0');

		try
		{
			$locale = setlocale(LC_NUMERIC, 'pl_PL.UTF-8', 'de_DE.UTF-8', 'fr_FR.UTF-8', 'Polish_Poland.1250', 'German_Germany.1252');
			if ($locale === FALSE OR localeconv()['decimal_point'] !== ',')
			{
				$this->markTestSkipped('No locale with a comma decimal separator is available.');
			}

			$this->assertSame('1.23456789', $db->quote(1.23456789));
		}
		finally
		{
			setlocale(LC_NUMERIC, $previous);
		}
	}

	public static function provider_serialize_precision(): array
	{
		return [['3'], ['17'], ['-1']];
	}

	#[DataProvider('provider_serialize_precision')]
	public function test_quote_ignores_and_preserves_serialize_precision(string $precision): void
	{
		$db = new Database_PDO('unittest_float_quoting', []);
		$previous = ini_get('serialize_precision');

		try
		{
			ini_set('serialize_precision', $precision);

			$this->assertSame('0.1', $db->quote(0.1));
			$this->assertSame(1.23456789, (float) $db->quote(1.23456789));
			$this->assertSame($precision, ini_get('serialize_precision'));
		}
		finally
		{
			ini_set('serialize_precision', $previous);
		}
	}

	public static function provider_non_finite_floats(): array
	{
		return [
			'positive infinity' => [INF, 'INF'],
			'negative infinity' => [-INF, '-INF'],
			'not a number' => [NAN, 'NAN'],
		];
	}

	#[DataProvider('provider_non_finite_floats')]
	public function test_quote_rejects_non_finite_float(float $value, string $name): void
	{
		$db = new Database_PDO('unittest_float_quoting', []);
		$precision = ini_get('serialize_precision');

		$this->expectException(Database_Exception::class);
		$this->expectExceptionMessage('Cannot quote non-finite float '.$name);

		try
		{
			$db->quote($value);
		}
		finally
		{
			$this->assertSame($precision, ini_get('serialize_precision'));
		}
	}
}
