<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests limit() and offset() values with and without strict limits.
 *
 * @package    Kohana/Database
 * @category   Test
 * @copyright  (c) Kohana Team
 * @license    https://github.com/hospicedev/konine/blob/master/LICENSE.md
 */
#[Group('kohana')]
#[Group('kohana.database')]
class Kohana_Database_Query_StrictLimitsTest extends Unittest_TestCase {

	protected function compile($query): string
	{
		return $query->compile(new Database_PDO('unittest_strict_limits', [
			'connection'   => ['dsn' => 'sqlite::memory:'],
			'table_prefix' => '',
			'identifier'   => '"',
		]));
	}

	protected function enable_strict_limits(): void
	{
		$this->setEnvironment(['Database_Query_Builder::$strict_limits' => TRUE]);
	}

	public function test_strict_limits_are_off_by_default(): void
	{
		$this->assertFalse(Database_Query_Builder::$strict_limits);
	}

	public static function provider_default_casts(): array
	{
		return [
			'false'          => [FALSE, 0],
			'empty string'   => ['', 0],
			'letters'        => ['abc', 0],
			'hexadecimal'    => ['0x1A', 0],
			'exponent'       => ['1e2', 100],
			'fraction'       => [1.5, 1],
			'negative'       => [-1, -1],
			'digits'         => ['0025', 25],
			'above maximum'  => ['92233720368547758080', PHP_INT_MAX],
		];
	}

	#[DataProvider('provider_default_casts')]
	public function test_values_are_cast_by_default(mixed $value, int $expected): void
	{
		$query = DB::select()->from('posts')->limit($value)->offset($value);

		$this->assertSame('SELECT * FROM "posts" LIMIT '.$expected.' OFFSET '.$expected, $this->compile($query));
	}

	public static function provider_valid_values(): array
	{
		return [
			'zero'                 => [0, 0],
			'integer'              => [10, 10],
			'maximum integer'      => [PHP_INT_MAX, PHP_INT_MAX],
			'digits'               => ['10', 10],
			'leading zeros'        => ['0025', 25],
			'zero string'          => ['0', 0],
			'zeros string'         => ['000', 0],
			'maximum string'       => [(string) PHP_INT_MAX, PHP_INT_MAX],
			'whole float'          => [5.0, 5],
			'result of floor()'    => [floor(7 / 2), 3],
		];
	}

	#[DataProvider('provider_valid_values')]
	public function test_strict_limits_accept_whole_numbers(mixed $value, int $expected): void
	{
		$this->enable_strict_limits();
		$query = DB::select()->from('posts')->limit($value)->offset($value);

		$this->assertSame('SELECT * FROM "posts" LIMIT '.$expected.' OFFSET '.$expected, $this->compile($query));
	}

	public function test_strict_limits_accept_null_to_reset(): void
	{
		$this->enable_strict_limits();
		$query = DB::select()->from('posts')->limit(10)->offset(20)->limit(NULL)->offset(NULL);

		$this->assertSame('SELECT * FROM "posts"', $this->compile($query));
	}

	public static function provider_invalid_values(): array
	{
		return [
			'false'               => [FALSE, 'bool'],
			'true'                => [TRUE, 'bool'],
			'empty string'        => ['', 'string'],
			'letters'             => ['abc', 'string'],
			'trailing letters'    => ['10abc', 'string'],
			'hexadecimal'         => ['0x1A', 'string'],
			'exponent'            => ['1e2', 'string'],
			'decimal string'      => ['5.0', 'string'],
			'plus sign'           => ['+10', 'string'],
			'negative string'     => ['-1', 'string'],
			'leading space'       => [' 10', 'string'],
			'trailing newline'    => ["10\n", 'string'],
			'non-ASCII digits'    => ['١٠', 'string'],
			'string above max'    => ['9223372036854775808', 'string'],
			'long digit string'   => ['92233720368547758080', 'string'],
			'negative integer'    => [-1, 'int'],
			'fraction'            => [1.5, 'float'],
			'negative float'      => [-5.0, 'float'],
			'float above maximum' => [(float) PHP_INT_MAX, 'float'],
			'infinity'            => [INF, 'float'],
			'not a number'        => [NAN, 'float'],
			'array'               => [[10], 'array'],
			'object'              => [new stdClass, 'stdClass'],
		];
	}

	#[DataProvider('provider_invalid_values')]
	public function test_strict_limits_reject_invalid_limit(mixed $value, string $type): void
	{
		$this->enable_strict_limits();

		$this->expectException(Kohana_Exception::class);
		$this->expectExceptionMessage('limit() expects NULL or a whole number from 0 to PHP_INT_MAX, invalid '.$type.' given');

		DB::select()->from('posts')->limit($value);
	}

	#[DataProvider('provider_invalid_values')]
	public function test_strict_limits_reject_invalid_offset(mixed $value, string $type): void
	{
		$this->enable_strict_limits();

		$this->expectException(Kohana_Exception::class);
		$this->expectExceptionMessage('offset() expects NULL or a whole number from 0 to PHP_INT_MAX, invalid '.$type.' given');

		DB::select()->from('posts')->offset($value);
	}

	public function test_strict_limits_keep_previous_value_after_rejection(): void
	{
		$this->enable_strict_limits();
		$query = DB::select()->from('posts')->limit(10);

		try
		{
			$query->limit(FALSE);
			$this->fail('An invalid limit should be rejected.');
		}
		catch (Kohana_Exception $e)
		{
			$this->assertSame('SELECT * FROM "posts" LIMIT 10', $this->compile($query));
		}
	}

	public function test_strict_limits_apply_to_update_and_delete(): void
	{
		$this->enable_strict_limits();

		foreach ([DB::update('posts')->set(['hidden' => 1]), DB::delete('posts')] as $query)
		{
			try
			{
				$query->limit(FALSE);
			}
			catch (Kohana_Exception $e)
			{
				$this->assertStringStartsWith('limit() expects', $e->getMessage());
				continue;
			}

			$this->fail(get_class($query).' should reject an invalid limit.');
		}
	}
}
