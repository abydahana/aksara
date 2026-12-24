<?php

/**
 * This file is part of Aksara CMS, both framework and publishing
 * platform.
 *
 * @author     Aby Dahana <abydahana@gmail.com>
 * @copyright  (c) Aksara Laboratory <https://aksaracms.com>
 * @license    MIT License
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the LICENSE.txt file.
 *
 * When the signs come, those who don't believe at "that time"
 * will have only two choices, commit suicide or become brutal.
 */

namespace Aksara\Modules\Auth\Controllers;

use Aksara\Libraries\Messaging;
use Aksara\Laboratory\Core;

class Forgot extends Core
{
    public function __construct()
    {
        parent::__construct();
    }

    public function index()
    {
        // Check if use is already signed in
        if (get_userdata('is_logged')) {
            return throw_exception(301, phrase('You were signed in.'), base_url('dashboard'), true);
        }

        if ($this->validToken($this->request->getPost('_token')) || ($this->apiClient && $this->request->getServer('REQUEST_METHOD') == 'POST')) {
            return $this->_validateForm();
        }

        helper('captcha');

        $this->setTitle(phrase('Reset Password'))
        ->setDescription(phrase('Reset your password and request new one.'))
        ->setIcon('mdi mdi-account-key-outline')

        ->setOutput('captcha', generate_captcha())

        ->render();
    }

    public function reset()
    {
        $query = $this->model->getWhere(
            'app_users_hashes',
            [
                'hash' => $this->request->getGet('hash')
            ],
            1
        )
        ->row();

        if (! $query) {
            return throw_exception(404, phrase('The page you requested does not exist or has already been archived.'), base_url());
        }

        $this->setTitle(phrase('Reset Password'))
        ->setDescription(phrase('Change your password with a new one.'))
        ->setIcon('mdi mdi-account-key-outline')

        ->formCallback('_resetPassword')

        ->render();
    }

    private function _validateForm()
    {
        // Set validation rules
        $this->formValidation->setRule('username', phrase('Username or email'), 'required');
        $this->formValidation->setRule('captcha', phrase('Bot Challenge'), 'required|regex_match[/' . get_userdata('captcha') . '/i]');

        // Validate form
        if ($this->formValidation->run($this->request->getPost()) === false) {
            // Validation error
            return throw_exception(400, $this->formValidation->getErrors());
        }

        $query = $this->model->select('
            user_id,
            email,
            first_name,
            last_name,
            status
        ')
        ->where('username', $this->request->getPost('username'))
        ->orWhere('email', $this->request->getPost('username'))
        ->getWhere(
            'app_users',
            [
            ],
            1
        )
        ->row();

        if (! $query) {
            return throw_exception(400, ['username' => phrase('The username or email you entered does not registered.')]);
        } elseif (! $query->status) {
            return throw_exception(400, ['username' => phrase('Your account is temporarily disabled or not yet activated.')]);
        }

        $query = $this->model->getWhere(
            'app_users',
            [
                'user_id' => $query->user_id
            ],
            1
        )
        ->row();

        if ($query) {
            $token = bin2hex(random_bytes(32));

            $messaging = new Messaging();

            $messaging->setEmail($query->email)
            ->setPhone($query->phone)
            ->setSubject(phrase('Request new password'))
            ->setMessage('
                <p>
                    ' . phrase('Hi') . ', <b>' . $query->first_name . ' ' . $query->last_name . '</b>
                </p>
                <p>
                    ' . phrase('Someone is recently asked to reset the password for an account linked to your email.') . ' ' . phrase('Please click the button below to reset your password.') . '
                </p>
                <p>
                    <a href="' . current_page('reset', ['hash' => $token]) . '" style="background:#007bff; color:#fff; text-decoration:none; font-weight:bold; border-radius:6px; padding:5px 10px; line-height:3">
                        ' . phrase('Reset Password') . '
                    </a>
                </p>
                <p>
                    ' . phrase('If this action is not requested by yourself, you can just ignore this email.') . '
                </p>
                <br />
                <br />
                <p>
                    <b>
                        ' . get_setting('office_name') . '
                    </b>
                    <br />
                    ' . get_setting('office_address') . '
                    <br />
                    ' . get_setting('office_phone') . '
                </p>
            ')
            ->send(true);

            // Delete previous password request
            $this->model->delete(
                'app_users_hashes',
                [
                    'user_id' => $query->user_id
                ]
            );

            // Insert new request
            $this->model->insert(
                'app_users_hashes',
                [
                    'user_id' => $query->user_id,
                    'hash' => $token
                ]
            );
        }

        // Unset stored captcha
        unset_userdata(['captcha', 'captcha_file']);

        return throw_exception(301, phrase('The password reset link has been sent to') . ' ' . $query->email, base_url('auth'));
    }

    public function _resetPassword()
    {
        $this->formValidation->setRule('password', phrase('New Password'), 'required');
        $this->formValidation->setRule('confirm_password', phrase('Password Confirmation'), 'required|matches[password]');

        if ($this->formValidation->run($this->request->getPost()) === false) {
            return throw_exception(400, $this->formValidation->getErrors());
        }

        $query = $this->model->select('
            app_users.user_id,
            app_users.email,
            app_users.phone,
            app_users.first_name,
            app_users.last_name,
            app_users.status
        ')
        ->join(
            'app_users',
            'app_users.user_id = app_users_hashes.user_id'
        )
        ->getWhere(
            'app_users_hashes',
            [
                'app_users_hashes.hash' => $this->request->getGet('hash')
            ],
            1
        )
        ->row();

        if (! $query) {
            return throw_exception(400, ['password' => phrase('Your password has been reset recently.')]);
        } elseif (! $query->status) {
            return throw_exception(400, ['password' => phrase('Your account is temporarily disabled or not yet activated.')]);
        }

        $messaging = new Messaging();

        $messaging->setEmail($query->email)
        ->setPhone($query->phone)
        ->setSubject(phrase('Password Reset Successfully'))
        ->setMessage('
            <p>
                ' . phrase('Hi') . ', <b>' . $query->first_name . ' ' . $query->last_name . '</b>
            </p>
            <p>
                ' . phrase('You have successfully reset your password.') . ' ' . phrase('Now you can sign in to our website using your new password.') . '
            </p>
            <p>
                ' . phrase('Please contact us directly if you still unable to signing in.') . '
            </p>
            <br />
            <br />
            <p>
                <b>
                    ' . get_setting('office_name') . '
                </b>
                <br />
                ' . get_setting('office_address') . '
                <br />
                ' . get_setting('office_phone') . '
            </p>
        ')
        ->send(true);

        $this->model->update(
            'app_users',
            [
                'password' => password_hash($this->request->getPost('password') . ENCRYPTION_KEY, PASSWORD_DEFAULT)
            ],
            [
                'user_id' => $query->user_id
            ]
        );

        $this->model->delete(
            'app_users_hashes',
            [
                'user_id' => $query->user_id
            ]
        );

        return throw_exception(301, phrase('You have successfully reset your password.'), base_url('auth', ['hash' => null]));
    }
}
