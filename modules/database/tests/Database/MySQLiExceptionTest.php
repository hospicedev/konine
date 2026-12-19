<?php

/**
 * Tests MySQLi error handling and query profiling.
 *
 * @package    Kohana/Database
 * @category   Test
 * @copyright  (c) Kohana Team
 * @license    https://github.com/hospicedev/konine/blob/master/LICENSE.md
 */
#[\PHPUnit\Framework\Attributes\Group('kohana')]
#[\PHPUnit\Framework\Attributes\Group('kohana.database')]
class Kohana_Database_MySQLiExceptionTest extends Unittest_TestCase {

	const INSTANCE = 'unittest_mysqli_exceptions';

	public function setUp(): void
	{
		parent::setUp();

		if ( ! extension_loaded('mysqli'))
		{
			$this->markTestSkipped('The mysqli extension is not available.');
		}
	}

	protected function database($connection)
	{
		$db = new Database_MySQLi(self::INSTANCE, ['connection' => []]);
		(new ReflectionProperty(Database::class, '_connection'))->setValue($db, $connection);

		return $db;
	}

	protected function exception_from(callable $operation)
	{
		try
		{
			$operation();
		}
		catch (Exception $e)
		{
			return $e;
		}

		$this->fail('Expected a database exception.');
	}

	protected function assert_database_exception(Exception $actual, $message, $code, ?mysqli_sql_exception $previous = NULL)
	{
		$this->assertInstanceOf(Database_Exception::class, $actual);
		$this->assertSame($message, $actual->getMessage());
		$this->assertSame($code, $actual->getCode());
		$this->assertSame($previous, $actual->getPrevious());
	}

	public function test_connect_preserves_the_original_exception_and_clears_the_connection()
	{
		$native = new mysqli_sql_exception('Connection refused', 2002);
		// Fail native argument conversion after the SSL path has initialised its handle.
		$host = new class($native) {
			public function __construct(private mysqli_sql_exception $exception) {}

			public function __toString(): string
			{
				throw $this->exception;
			}
		};
		$db = new Database_MySQLi(self::INSTANCE, ['connection' => ['hostname' => $host, 'ssl' => []]]);

		$actual = $this->exception_from(fn () => $db->connect());

		$this->assertNull(self::readAttribute($db, '_connection'));
		$this->assert_database_exception($actual, 'Connection refused', 2002, $native);
	}

	public static function provider_native_operations(): array
	{
		return [
			'set_charset' => ['set_charset', ['utf8mb4'], 'set_charset', 'utf8mb4', TRUE],
			'SET NAMES fallback' => ['set_charset', ['utf8mb4'], 'query', "SET NAMES 'utf8mb4'", TRUE],
			'transaction isolation' => ['begin', ['READ COMMITTED'], 'query', 'SET TRANSACTION ISOLATION LEVEL READ COMMITTED', TRUE],
			'start transaction' => ['begin', [], 'query', 'START TRANSACTION', FALSE],
			'commit' => ['commit', [], 'query', 'COMMIT', FALSE],
			'rollback' => ['rollback', [], 'query', 'ROLLBACK', FALSE],
			'escape' => ['escape', ['text'], 'real_escape_string', 'text', TRUE],
		];
	}

	protected function mock_connection($method)
	{
		return $this->getMockBuilder(Kohana_Database_MySQLiExceptionTest_Connection::class)
			->onlyMethods([$method])
			->getMock();
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('provider_native_operations')]
	public function test_translates_mysqli_exceptions($method, array $args, $native_method, $native_arg, $false_throws)
	{
		$this->setEnvironment(['Database_MySQLi::$_set_names' => $method === 'set_charset' AND $native_method === 'query']);
		$native = new mysqli_sql_exception('Native MySQLi error', 2013);
		$connection = $this->mock_connection($native_method);
		$connection->expects($this->once())->method($native_method)->with($native_arg)->willThrowException($native);
		$db = $this->database($connection);

		$actual = $this->exception_from(fn () => $db->$method(...$args));

		$this->assert_database_exception($actual, 'Native MySQLi error', 2013, $native);
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('provider_native_operations')]
	public function test_preserves_false_return_behaviour($method, array $args, $native_method, $native_arg, $false_throws)
	{
		$this->setEnvironment(['Database_MySQLi::$_set_names' => $method === 'set_charset' AND $native_method === 'query']);
		$connection = $this->mock_connection($native_method);
		$connection->expects($this->once())->method($native_method)->with($native_arg)->willReturn(FALSE);
		$db = $this->database($connection);

		if ($false_throws)
		{
			$actual = $this->exception_from(fn () => $db->$method(...$args));
			$this->assert_database_exception($actual, $connection->error, $connection->errno);
		}
		else
		{
			$this->assertFalse($db->$method(...$args));
		}
	}

	public static function provider_query_failures(): array
	{
		return ['reported failure' => [FALSE], 'native exception' => [TRUE]];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('provider_query_failures')]
	public function test_query_preserves_error_format_and_removes_failed_benchmark($throws)
	{
		$this->setEnvironment(['Kohana::$profiling' => TRUE, 'Profiler::$_marks' => []]);
		$sql = 'SELECT 1';
		$group = 'database ('.self::INSTANCE.')';
		$native = $throws ? new mysqli_sql_exception('Native query error', 1064) : NULL;
		$connection = $this->mock_connection('query');
		$connection->expects($this->once())->method('query')->with($sql)->willReturnCallback(function () use ($group, $sql, $native) {
			$this->assertArrayHasKey($sql, Profiler::groups()[$group]);

			if ($native !== NULL)
			{
				throw $native;
			}

			return FALSE;
		});
		$db = $this->database($connection);
		$db->last_query = 'previous query';

		$actual = $this->exception_from(fn () => $db->query(Database::SELECT, $sql));

		$this->assertArrayNotHasKey($group, Profiler::groups());
		$this->assertSame('previous query', $db->last_query);
		$message = $native?->getMessage() ?? $connection->error;
		$code = $native?->getCode() ?? $connection->errno;
		$this->assert_database_exception($actual, $message.' [ '.$sql.' ]', $code, $native);
	}

	public function test_preserves_successful_return_values()
	{
		$this->setEnvironment(['Database_MySQLi::$_set_names' => FALSE, 'Kohana::$profiling' => FALSE]);
		$db = $this->database(new Kohana_Database_MySQLiExceptionTest_Connection);

		$this->assertNull($db->set_charset('utf8mb4'));
		$this->assertTrue($db->begin('READ COMMITTED'));
		$this->assertTrue($db->commit());
		$this->assertTrue($db->rollback());
		$this->assertSame("'text'", $db->escape('text'));
		$this->assertSame([7, 3], $db->query(Database::INSERT, 'INSERT INTO test VALUES (1)'));
		$this->assertSame(3, $db->query(Database::UPDATE, 'UPDATE test SET id = 2'));
		$this->assertSame('UPDATE test SET id = 2', $db->last_query);
	}

	public static function provider_reporting_modes(): array
	{
		return [
			'strict' => [TRUE],
			'off' => [FALSE],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('provider_reporting_modes')]
	public function test_connect_handles_session_variable_failure($strict)
	{
		$port = getenv('KONINE_TEST_MYSQLI_PORT');
		if ($port === FALSE)
		{
			$this->markTestSkipped('Set KONINE_TEST_MYSQLI_PORT for a local test MySQL or MariaDB server.');
		}

		$db = new Database_MySQLi(self::INSTANCE, ['connection' => [
			'hostname' => '127.0.0.1',
			'port' => (int) $port,
			'username' => getenv('KONINE_TEST_MYSQLI_USER') ?: 'root',
			'password' => getenv('KONINE_TEST_MYSQLI_PASSWORD') ?: '',
			'variables' => ['konine_test_unknown_session_variable' => 1],
		]]);
		$driver = new mysqli_driver;
		$previous_mode = $driver->report_mode;
		$mode = $strict ? MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT : MYSQLI_REPORT_OFF;
		mysqli_report($mode);

		try
		{
			if ($strict)
			{
				$actual = $this->exception_from(fn () => $db->connect());
				$this->assertInstanceOf(Database_Exception::class, $actual);
				$native = $actual->getPrevious();
				$this->assertInstanceOf(mysqli_sql_exception::class, $native);
				$this->assert_database_exception($actual, $native->getMessage(), 1193, $native);
				$this->assertSame(1193, $native->getCode());
			}
			else
			{
				$this->assertNull($db->connect());
				$this->assertSame(1193, self::readAttribute($db, '_connection')->errno);
			}

			$this->assertSame($mode, $driver->report_mode);
		}
		finally
		{
			mysqli_report($previous_mode);
			$property = new ReflectionProperty(Database::class, '_connection');
			$connection = $property->getValue($db);
			if ($connection instanceof mysqli)
			{
				$property->setValue($db, NULL);
				$connection->close();
			}
		}
	}
}

/** A local stand-in for the three operations used by the driver. */
class Kohana_Database_MySQLiExceptionTest_Connection {

	public $error = 'Reported MySQLi error';
	public $errno = 2013;
	public $insert_id = 7;
	public $affected_rows = 3;

	public function query($sql)
	{
		return TRUE;
	}

	public function set_charset($charset)
	{
		return TRUE;
	}

	public function real_escape_string($value)
	{
		return $value;
	}
}
