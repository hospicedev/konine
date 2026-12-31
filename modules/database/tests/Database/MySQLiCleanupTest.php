<?php

/**
 * Integration tests for the lifecycle of native MySQLi handles.
 *
 * @package    Kohana/Database
 * @category   Test
 * @copyright  (c) Kohana Team
 * @license    https://github.com/hospicedev/konine/blob/master/LICENSE.md
 */
#[\PHPUnit\Framework\Attributes\Group('kohana')]
#[\PHPUnit\Framework\Attributes\Group('kohana.database')]
class Kohana_Database_MySQLiCleanupTest extends Unittest_TestCase {

	const INSTANCE = 'unittest_mysqli_cleanup';

	protected $db;
	protected $config;
	protected $report_mode;

	public function setUp(): void
	{
		parent::setUp();

		if ( ! extension_loaded('mysqli'))
		{
			$this->markTestSkipped('The mysqli extension is not available.');
		}

		$port = getenv('KONINE_TEST_MYSQLI_PORT');
		$password = getenv('KONINE_TEST_MYSQLI_PASSWORD');
		if ($port === FALSE OR $password === FALSE OR $password === '')
		{
			$this->markTestSkipped('Set KONINE_TEST_MYSQLI_PORT and KONINE_TEST_MYSQLI_PASSWORD for a password-protected local test server.');
		}

		$this->report_mode = (new mysqli_driver)->report_mode;
		mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

		$this->config = [
			'type' => 'MySQLi',
			'connection' => [
				'hostname' => '127.0.0.1',
				'port' => (int) $port,
				'username' => getenv('KONINE_TEST_MYSQLI_USER') ?: 'root',
				'password' => $password,
			],
		];
		$this->db = Database::instance(self::INSTANCE, $this->config);
		$this->db->connect();
	}

	public function tearDown(): void
	{
		try
		{
			if ($this->db !== NULL)
			{
				// Detach any remaining handle before closing it, including on the pre-fix driver.
				$property = new ReflectionProperty(Database::class, '_connection');
				$connection = $property->getValue($this->db);
				$property->setValue($this->db, NULL);
				unset(Database::$instances[self::INSTANCE]);
				if ($connection instanceof mysqli)
				{
					$connection->close();
				}
			}
		}
		finally
		{
			if ($this->report_mode !== NULL)
			{
				mysqli_report($this->report_mode);
			}

			parent::tearDown();
		}
	}

	public function test_disconnect_closes_native_connection()
	{
		$connection = self::readAttribute($this->db, '_connection');
		$this->assertInstanceOf(mysqli::class, $connection);
		$this->assertTrue($this->db->disconnect());

		$this->expectException(Error::class);
		$this->expectExceptionMessage('mysqli object is already closed');
		$connection->query('SELECT 1');
	}

	public function test_disconnect_clears_connection_and_unregisters_instance_only_once()
	{
		$this->assertSame($this->db, Database::$instances[self::INSTANCE]);
		$this->assertTrue($this->db->disconnect());
		$this->assertNull(self::readAttribute($this->db, '_connection'));
		$this->assertArrayNotHasKey(self::INSTANCE, Database::$instances);

		$this->assertTrue($this->db->disconnect());
		$this->assertArrayNotHasKey(self::INSTANCE, Database::$instances);
	}

	public function test_destroying_old_connection_keeps_replacement_registered()
	{
		unset(Database::$instances[self::INSTANCE]);
		$this->db = Database::instance(self::INSTANCE, $this->config);

		$this->assertSame($this->db, Database::instance(self::INSTANCE, $this->config));
	}

	public function test_disconnect_after_failed_connection_with_reporting_off()
	{
		$this->db->disconnect();
		mysqli_report(MYSQLI_REPORT_OFF);
		$this->config['connection']['database'] = 'konine_missing_'.bin2hex(random_bytes(8));
		$this->db = Database::instance(self::INSTANCE, $this->config);
		// Suppress the expected connection warning so Kohana does not convert it to an exception.
		@$this->db->connect();

		$connection = self::readAttribute($this->db, '_connection');
		$this->assertNotSame(0, $connection->connect_errno);
		$this->assertTrue($this->db->disconnect());
		$this->assertNull(self::readAttribute($this->db, '_connection'));
		$this->assertArrayNotHasKey(self::INSTANCE, Database::$instances);
		$this->assertTrue($this->db->disconnect());
	}

	public function test_reuse_after_disconnect_requires_a_fresh_instance()
	{
		$old = $this->db;
		$credentials = self::readAttribute($old, '_config')['connection'];
		$this->assertArrayNotHasKey('username', $credentials);
		$this->assertArrayNotHasKey('password', $credentials);
		$this->assertTrue($old->disconnect());

		try
		{
			$old->query(Database::SELECT, 'SELECT 1 AS value');
			$this->fail('The disconnected instance should no longer have credentials to reconnect.');
		}
		catch (Database_Exception $e)
		{
			$this->assertNull(self::readAttribute($old, '_connection'));
		}

		$this->db = Database::instance(self::INSTANCE, $this->config);
		$this->assertNotSame($old, $this->db);
		$this->assertSame(1, (int) $this->db->query(Database::SELECT, 'SELECT 1 AS value')->get('value'));
	}

	public function test_destructor_frees_native_result()
	{
		$result = $this->db->query(Database::SELECT, 'SELECT 1 AS value');
		$native = self::readAttribute($result, '_result');
		$this->assertInstanceOf(mysqli_result::class, $native);

		// Hold the native result so only explicit cleanup by the wrapper can free it.
		unset($result);

		$this->expectException(Error::class);
		$this->expectExceptionMessage('mysqli_result object is already closed');
		$native->fetch_assoc();
	}
}
