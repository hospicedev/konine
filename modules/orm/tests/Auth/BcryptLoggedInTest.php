<?php

/**
 * Tests that Auth_ORM::logged_in() and Auth_Bcrypt::logged_in() check roles,
 * against an in-memory SQLite database. Backported from the 3.5.0 test suite
 * (modules/orm/tests/Auth/ORMTest.php on master), keeping only the
 * logged_in() tests and the setup they need.
 *
 * @package    Kohana/Auth
 * @group      kohana
 * @group      kohana.auth
 * @group      kohana.orm
 * @category   Test
 * @author     Kohana Team
 * @copyright  (c) Kohana Team
 * @license    https://github.com/hospicedev/konine/blob/master/LICENSE.md
 * @see        https://github.com/hospicedev/konine/issues/71
 */
class Kohana_Auth_BcryptLoggedInTest extends Unittest_TestCase
{
	/**
	 * @var Database
	 */
	protected $db;

	public function setUp(): void
	{
		parent::setUp();

		if ( ! extension_loaded('pdo_sqlite'))
		{
			$this->markTestSkipped('The pdo_sqlite extension is not available');
		}

		$this->db = Database::instance('unittest_auth', [
			'type'         => 'PDO',
			'connection'   => [
				'dsn'        => 'sqlite::memory:',
				'persistent' => FALSE,
			],
			'table_prefix' => '',
			'caching'      => FALSE,
		]);

		// Model_User and Model_Role use the default database group, and ORM
		// caches each model's connection and columns. Database_PDO cannot
		// list columns, so they are provided here. Model_Auth_User::filters()
		// calls Auth::instance(), which must not start a native session.
		$this->setEnvironment([
			'Database::$default'         => 'unittest_auth',
			'Kohana_ORM::$_init_cache'   => [],
			'Kohana_ORM::$_column_cache' => [
				'user' => array_fill_keys(['id', 'email', 'username', 'password', 'logins', 'last_login'], ['type' => 'string']),
				'role' => array_fill_keys(['id', 'name', 'description'], ['type' => 'string']),
			],
			'Kohana_Auth::$_instance'    => NULL,
			'Session::$instances'        => ['unittest_auth' => new Session_Auth_BcryptLoggedIn] + Session::$instances,
			'auth.driver'                => 'ORM',
			'auth.hash_method'           => 'sha256',
			'auth.hash_key'              => 'unittest-key',
			'auth.cost'                  => 10,
			'auth.session_type'          => 'unittest_auth',
			'auth.session_key'           => 'auth_user',
		]);

		$statements = [
			'CREATE TABLE roles (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL UNIQUE, description TEXT NOT NULL)',
			'CREATE TABLE roles_users (user_id INTEGER NOT NULL, role_id INTEGER NOT NULL, PRIMARY KEY (user_id, role_id))',
			"CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, email TEXT NOT NULL UNIQUE, username TEXT NOT NULL DEFAULT '' UNIQUE, password TEXT NOT NULL, logins INTEGER NOT NULL DEFAULT 0, last_login INTEGER)",
			'CREATE TABLE user_tokens (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, user_agent TEXT NOT NULL, token TEXT NOT NULL UNIQUE, created INTEGER NOT NULL, expires INTEGER NOT NULL)',
			"INSERT INTO roles (id, name, description) VALUES (1, 'login', 'Login privileges'), (2, 'admin', 'Administrative user')",
		];

		foreach ($statements as $sql)
		{
			$this->db->query(NULL, $sql);
		}
	}

	public function tearDown(): void
	{
		if ($this->db)
		{
			$this->db->disconnect();
			$this->db = NULL;
		}

		unset(Database::$instances['unittest_auth']);

		parent::tearDown();
	}

	/**
	 * Returns Auth::instance() for the given driver, so the driver under test
	 * is also the one Model_Auth_User::filters() hashes passwords with.
	 *
	 * @param  string $driver
	 * @return Auth
	 */
	protected function auth($driver)
	{
		$this->setEnvironment(['auth.driver' => $driver]);

		return Auth::instance();
	}

	/**
	 * Inserts a user with the given password hash and role ids.
	 *
	 * @param  string $username
	 * @param  string $password Stored password hash
	 * @param  array  $roles    Role ids
	 * @return void
	 */
	protected function insert_user($username, $password, array $roles)
	{
		list($id) = DB::insert('users', ['username', 'email', 'password'])
			->values([$username, $username.'@example.com', $password])
			->execute($this->db);

		foreach ($roles as $role)
		{
			DB::insert('roles_users', ['user_id', 'role_id'])
				->values([$id, $role])
				->execute($this->db);
		}
	}

	/**
	 * Provider for test_logged_in_checks_roles()
	 *
	 * Each driver is run with the same role checks. The user has only the
	 * 'login' role.
	 *
	 * @return array of [$driver, $role, $expected], keyed by description
	 */
	public static function provider_logged_in_checks_roles()
	{
		$cases = [
			'no role'                    => [NULL, TRUE],
			'role the user has'          => ['login', TRUE],
			'role the user lacks'        => ['admin', FALSE],
			'unknown role'               => ['no-such-role', FALSE],
			'array of roles the user has' => [['login'], TRUE],
			'array with a missing role'  => [['login', 'admin'], FALSE],
			'array with an unknown role' => [['login', 'no-such-role'], FALSE],
		];

		$data = [];

		foreach (['ORM', 'Bcrypt'] as $driver)
		{
			foreach ($cases as $name => $case)
			{
				$data[$driver.': '.$name] = array_merge([$driver], $case);
			}
		}

		return $data;
	}

	/**
	 * logged_in($role) must check the requested role(s), not just that a user
	 * is logged in. Auth_Bcrypt used to inherit Auth::logged_in(), which
	 * ignores $role, so any logged-in user passed every role check.
	 *
	 * @test
	 * @dataProvider provider_logged_in_checks_roles
	 * @covers Auth_ORM::logged_in
	 * @covers Auth_Bcrypt::logged_in
	 * @param string $driver   Auth driver
	 * @param mixed  $role     Role name, array of role names, or NULL
	 * @param bool   $expected Expected result
	 */
	public function test_logged_in_checks_roles($driver, $role, $expected)
	{
		$auth = $this->auth($driver);
		$this->insert_user('member', $auth->hash('password'), [1]);

		$auth->force_login('member');

		$this->assertSame($expected, $auth->logged_in($role));
	}

	/**
	 * Static provider of both ORM-backed drivers, for the logged_in() tests
	 *
	 * @return array
	 */
	public static function provider_logged_in_drivers()
	{
		return [
			'ORM'    => ['ORM'],
			'Bcrypt' => ['Bcrypt'],
		];
	}

	/**
	 * A role ORM object is checked against the user's roles too.
	 *
	 * @test
	 * @dataProvider provider_logged_in_drivers
	 * @covers Auth_ORM::logged_in
	 * @covers Auth_Bcrypt::logged_in
	 * @param string $driver Auth driver
	 */
	public function test_logged_in_checks_role_object($driver)
	{
		$auth = $this->auth($driver);
		$this->insert_user('member', $auth->hash('password'), [1]);
		$this->insert_user('boss', $auth->hash('password'), [1, 2]);

		$admin = ORM::factory('Role', ['name' => 'admin']);

		$auth->force_login('member');
		$this->assertFalse($auth->logged_in($admin), 'User without the role');

		$auth->force_login('boss');
		$this->assertTrue($auth->logged_in($admin), 'User with the role');
	}

	/**
	 * Without a role, Auth_Bcrypt::logged_in() keeps the behaviour it
	 * inherited from Auth::logged_in(): any user in the session counts, even
	 * an object that is not a loaded Model_User. A role check still fails
	 * for such a user, because its roles cannot be checked.
	 *
	 * @test
	 * @covers Auth_Bcrypt::logged_in
	 */
	public function test_bcrypt_logged_in_without_role_accepts_any_session_user()
	{
		$auth = $this->auth('Bcrypt');

		$auth->force_login(new stdClass);

		$this->assertTrue($auth->logged_in(), 'No role: any session user, as before');
		$this->assertTrue($auth->logged_in([]), 'Empty role array means no role check');
		$this->assertFalse($auth->logged_in('login'), 'Role check needs a Model_User');

		$auth->force_login(ORM::factory('User'));

		$this->assertTrue($auth->logged_in(), 'No role: an unloaded user still counts, as before');
		$this->assertFalse($auth->logged_in('login'), 'Role check needs a loaded user');
	}

	/**
	 * With nobody logged in, every check fails, with or without a role.
	 *
	 * @test
	 * @dataProvider provider_logged_in_drivers
	 * @covers Auth_ORM::logged_in
	 * @covers Auth_Bcrypt::logged_in
	 * @param string $driver Auth driver
	 */
	public function test_logged_in_is_false_without_user($driver)
	{
		$auth = $this->auth($driver);

		$this->assertFalse($auth->logged_in());
		$this->assertFalse($auth->logged_in('login'));
		$this->assertFalse($auth->logged_in(['login']));
	}
}

/**
 * Session driver that keeps everything in memory, so the tests don't need a
 * native session.
 */
class Session_Auth_BcryptLoggedIn extends Session
{
	protected function _read($id = NULL)
	{
		return NULL;
	}

	protected function _regenerate()
	{
		return 'unittest';
	}

	protected function _write()
	{
		return TRUE;
	}

	protected function _destroy()
	{
		return TRUE;
	}

	protected function _restart()
	{
		return TRUE;
	}
}
