<?php

/**
 * Test case for Kohana_Database_PDO, run against an in-memory SQLite database.
 *
 * @package    Kohana/Database
 * @group      kohana
 * @group      kohana.database
 * @category   Test
 * @author     Kohana Team
 * @copyright  (c) Kohana Team
 * @license    https://github.com/hospicedev/konine/blob/master/LICENSE.md
 */

class Kohana_Database_PDOTest extends Unittest_TestCase
{
	public function setUp(): void
	{
		parent::setUp();

		if ( ! extension_loaded('pdo_sqlite'))
		{
			$this->markTestSkipped('The pdo_sqlite extension is not available.');
		}
	}

	/**
	 * Creates an unregistered PDO database instance, so tests never touch
	 * Database::$instances.
	 *
	 * @param   string  $dsn
	 * @return  Database_PDO
	 */
	protected function database($dsn = 'sqlite::memory:')
	{
		return new Database_PDO('unittest_pdo', [
			'type'       => 'PDO',
			'connection' => [
				'dsn'        => $dsn,
				'persistent' => FALSE,
			],
		]);
	}

	/**
	 * connect() must create the driver-specific PDO subclass, so the
	 * non-deprecated Pdo\Sqlite methods are available.
	 *
	 * @test
	 * @covers Database_PDO::connect
	 */
	public function test_connect_creates_driver_specific_connection()
	{
		$db = $this->database();
		$db->connect();

		$this->assertInstanceOf(Pdo\Sqlite::class, self::readAttribute($db, '_connection'));
	}

	/**
	 * @test
	 * @covers Database_PDO::connect
	 */
	public function test_connect_converts_pdo_exception_to_database_exception()
	{
		$this->expectException(Database_Exception::class);

		$this->database('konine-invalid-driver:')->connect();
	}

	/**
	 * @test
	 * @covers Database_PDO::create_function
	 */
	public function test_create_function_registers_sql_function()
	{
		$db = $this->database();

		$this->assertTrue($db->create_function('konine_double', function ($value) {
			return $value * 2;
		}, 1));

		$this->assertEquals(42, $db->query(Database::SELECT, 'SELECT konine_double(21) AS result')->get('result'));
	}

	/**
	 * @test
	 * @covers Database_PDO::create_aggregate
	 */
	public function test_create_aggregate_registers_sql_aggregate()
	{
		$db = $this->database();

		$this->assertTrue($db->create_aggregate(
			'konine_sum_squares',
			function ($total, $row, $value) {
				return (int) $total + $value * $value;
			},
			function ($total) {
				return (int) $total;
			},
			1
		));

		$db->query(Database::INSERT, 'CREATE TABLE numbers (value INTEGER)');
		$db->query(Database::INSERT, 'INSERT INTO numbers (value) VALUES (1), (2), (3)');

		$this->assertEquals(14, $db->query(Database::SELECT, 'SELECT konine_sum_squares(value) AS result FROM numbers')->get('result'));
	}
}
