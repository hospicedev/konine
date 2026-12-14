<?php

/**
 * Bcrypt Auth driver.
 * @package    Kohana/Auth
 * @author     Kohana Team
 * @copyright  (c) Kohana Team
 * @license    http://kohanaframework.org/license
 */
class Kohana_Auth_Bcrypt extends Auth {

    public function __construct($config = [])
    {
        if ( ! isset($config['cost']) OR ! is_numeric($config['cost']) OR $config['cost'] < 10)
        {
            throw new Kohana_Exception(__CLASS__ . ' cost parameter must be set and must be integer >= 10');
        }
        parent::__construct($config);
    }

    /**
     * Logs a user in, based on the authautologin cookie.
     *
     * @return  mixed
     */
    public function auto_login()
    {
        if ($token = Cookie::get('authautologin'))
        {
            // Load the token and user
            $token = ORM::factory('User_Token', ['token' => $token]);

            if ($token->loaded() AND $token->user->loaded())
            {
                if ($token->user_agent === hash('sha256', Request::$user_agent))
                {
                    // Save the token to create a new unique token
                    $token->save();

                    // Set the new token
                    Cookie::set('authautologin', $token->token, $token->expires - time());

                    // Complete the login with the found data
                    $this->complete_login($token->user);

                    // Automatic login was successful
                    return $token->user;
                }

                // Token is invalid
                $token->delete();
            }
        }

        return FALSE;
    }

    /**
     * Gets the currently logged in user from the session (with auto_login check).
     * Returns $default if no user is currently logged in.
     *
     * @param   mixed    $default to return in case user isn't logged in
     * @return  mixed
     */
    public function get_user($default = NULL)
    {
        $user = parent::get_user($default);

        if ($user === $default)
        {
            // check for "remembered" login
            if (($user = $this->auto_login()) === FALSE)
                return $default;
        }

        return $user;
    }

    /**
     * Checks if a session is active and, optionally, that the user holds the
     * given role(s). Works like [Auth_ORM::logged_in].
     *
     * Without a role (NULL, or an empty string or array) this behaves exactly
     * like [Auth::logged_in]: any user in the session counts. With a role,
     * the user must be a loaded Model_User that holds every requested role.
     *
     * [!!] Don't pass a role taken from user input: an empty or falsy value
     *      (such as '' or '0') means no role check.
     *
     *     // Is anyone logged in?
     *     $auth->logged_in();
     *
     *     // Is the user an admin?
     *     $auth->logged_in('admin');
     *
     *     // Does the user hold both roles?
     *     $auth->logged_in(['login', 'admin']);
     *
     * @param   mixed    $role Role name string, role ORM object, or array with role names
     * @return  boolean
     */
    public function logged_in($role = NULL)
    {
        if ( ! $role)
        {
            // No role requested: keep the behaviour inherited from Auth
            return parent::logged_in();
        }

        // Get the user from the session (or an autologin cookie)
        $user = $this->get_user();

        if ( ! ($user instanceof Model_User) OR ! $user->loaded())
        {
            // Roles can only be checked for a loaded ORM user
            return FALSE;
        }

        if (is_array($role))
        {
            // Get all the roles
            $roles = ORM::factory('Role')
                ->where('name', 'IN', $role)
                ->find_all()
                ->as_array(NULL, 'id');

            // Make sure all the roles are valid ones
            if (count($roles) !== count($role))
                return FALSE;
        }
        elseif ( ! is_object($role))
        {
            // Load the role
            $roles = ORM::factory('Role', ['name' => $role]);

            if ( ! $roles->loaded())
                return FALSE;
        }
        else
        {
            $roles = $role;
        }

        return $user->has('roles', $roles);
    }

    /**
     * Log a user out and remove any autologin cookies.
     *
     * @param   boolean  $destroy     completely destroy the session
     * @param	boolean  $logout_all  remove all tokens for user
     * @return  boolean
     */
    public function logout($destroy = FALSE, $logout_all = FALSE)
    {
        // Set by force_login()
        $this->_session->delete('auth_forced');

        if ($token = Cookie::get('authautologin'))
        {
            // Delete the autologin cookie to prevent re-login
            Cookie::delete('authautologin');

            // Clear the autologin token from the database
            $token = ORM::factory('User_Token', ['token' => $token]);

            if ($token->loaded() AND $logout_all)
            {
                // Delete all user tokens. This isn't the most elegant solution but does the job
                $tokens = ORM::factory('User_Token')->where('user_id', '=', $token->user_id)->find_all();

                foreach ($tokens as $_token)
                {
                    $_token->delete();
                }
            }
            elseif ($token->loaded())
            {
                $token->delete();
            }
        }

        return parent::logout($destroy);
    }

    /**
     * Performs login on user
     * @param string $username Username
     * @param string $password Password
     * @param bool $remember Remembers login
     * @return boolean
     * @throws Kohana_Exception
     */
    protected function _login($username, $password, $remember = FALSE)
    {
        if ( ! is_string($username) OR ! is_string($password) OR ! is_bool($remember))
        {
            throw new Kohana_Exception('Username and password must be strings, remember must be bool');
        }

        // Load the user
        $user = ORM::factory('User');
        $user->where($user->unique_key($username), '=', $username)->find();

        if ($user->loaded() AND $user->has('roles', ORM::factory('Role', ['name' => 'login'])) AND password_verify($password, $user->password))
        {
            if ($remember === TRUE)
            {
                // Token data
                $data = [
                    'user_id' => $user->pk(),
                    'expires' => time() + $this->_config['lifetime'],
                    'user_agent' => hash('sha256', Request::$user_agent),
                ];

                // Create a new autologin token
                $token = ORM::factory('User_Token')
                        ->values($data)
                        ->create();

                // Set the autologin cookie
                Cookie::set('authautologin', $token->token, $this->_config['lifetime']);
            }

            $this->complete_login($user);
            $user->complete_login();

            if (password_needs_rehash($user->password, PASSWORD_BCRYPT, ['cost' => $this->_config['cost']]))
            {
                $user->password = $password;
                $user->save();
            }

            return TRUE;
        }
        
        return FALSE;
    }

    /**
	 * Compare password with original (hashed). Works for current (logged in) user
	 *
	 * @param   string  $password
	 * @return  boolean
	 */
    public function check_password($password)
    {
        $user = $this->get_user();

        if ( ! $user)
        {
            return false;
        }

        return password_verify($password, $user->password);
    }

    /**
     * Get the stored password for a username.
     *
     * @param   mixed   $user  username string, or user ORM object
     * @return  string
     */
    public function password($user)
    {
        if ( ! is_object($user))
        {
            $username = $user;

            // Load the user
            $user = ORM::factory('User');
            $user->where($user->unique_key($username), '=', $username)->find();
        }

        return $user->password;
    }

    /**
     * Forces a user to be logged in, without specifying a password.
     *
     * @param   mixed    $user                    username string, or user ORM object
     * @param   boolean  $mark_session_as_forced  mark the session as forced
     * @throws  Kohana_Exception  when a username string does not match a user
     * @return  boolean
     */
    public function force_login($user, $mark_session_as_forced = FALSE)
    {
        if ( ! is_object($user))
        {
            $username = $user;

            // Load the user
            $user = ORM::factory('User');
            $user->where($user->unique_key($username), '=', $username)->find();

            if ( ! $user->loaded())
            {
                // Refuse to complete a login for a user that does not exist,
                // rather than writing a session entry for an empty ORM stub.
                throw new Kohana_Exception('Cannot force login for unknown user :user', [':user' => $username]);
            }
        }

        if ($mark_session_as_forced === TRUE)
        {
            // Mark the session as forced, to prevent users from changing account information
            $this->_session->set('auth_forced', TRUE);
        }

        // Run the standard completion
        $this->complete_login($user);
    }

    /**
     * @inheritdoc
     */
    public function hash($str)
    {
        return password_hash($str, PASSWORD_BCRYPT, [
            'cost' => $this->_config['cost']
        ]);
    }

}
