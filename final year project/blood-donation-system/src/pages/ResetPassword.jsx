import { useState } from 'react';
import { Link, useSearchParams } from 'react-router';

import { setPassword } from '../services/authApi';
import systemConfig from '../config/systemConfig';

import '../styles/login.css';


function ResetPassword() {
  const [searchParams] = useSearchParams();

  const token = searchParams.get('token') || '';

  const [temporaryPassword, setTemporaryPassword] =
    useState('');

  const [newPassword, setNewPassword] =
    useState('');

  const [confirmPassword, setConfirmPassword] =
    useState('');

  const [message, setMessage] = useState('');
  const [success, setSuccess] = useState(false);
  const [isUpdating, setIsUpdating] = useState(false);


  async function handleSubmit(event) {
    event.preventDefault();

    if (isUpdating) {
      return;
    }

    if (newPassword !== confirmPassword) {
      setMessage('Passwords do not match.');
      return;
    }

    try {
      setIsUpdating(true);
      setMessage('');

      /*
       * With a token the user is proving identity from the email link.
       * Without one they are already signed in with a temporary password
       * and are proving it with the password they hold.
       */
      const response = await setPassword(
        token
          ? {
              token,
              temporary_password:
                temporaryPassword,
              new_password: newPassword,
            }
          : {
              current_password:
                temporaryPassword,
              new_password: newPassword,
            }
      );

      setSuccess(true);

      setMessage(
        response.message ||
          'Password updated successfully.'
      );
    } catch (error) {
      setMessage(error.message);
    } finally {
      setIsUpdating(false);
    }
  }


  if (success) {
    return (
      <main className="login-page">
        <div className="login-container">
          <div className="login-heading">
            <p>{systemConfig.systemName.toUpperCase()}</p>

            <h1>Password Updated</h1>

            <span>
              You can now sign in with your new
              password.
            </span>
          </div>

          <p className="login-message">{message}</p>

          <p className="login-links">
            <Link to="/hospital-login">
              Go to hospital login
            </Link>
          </p>
        </div>
      </main>
    );
  }


  return (
    <main className="login-page">
      <div className="login-container">
        <div className="login-heading">
          <p>{systemConfig.systemName.toUpperCase()}</p>

          <h1>Set Your Password</h1>

          <span>
            {token
              ? 'Enter the temporary password from your email, then choose a new password.'
              : 'Choose a new password to replace your temporary one.'}
          </span>
        </div>

        <form
          className="login-form"
          onSubmit={handleSubmit}
        >
          <div className="login-form-group">
            <label htmlFor="temporaryPassword">
              {token
                ? 'Temporary Password'
                : 'Current Password'}
            </label>

            <input
              type="password"
              id="temporaryPassword"
              placeholder={
                token
                  ? 'Enter the temporary password'
                  : 'Enter your current password'
              }
              value={temporaryPassword}
              onChange={(event) =>
                setTemporaryPassword(
                  event.target.value
                )
              }
              required
            />
          </div>

          <div className="login-form-group">
            <label htmlFor="newPassword">
              New Password
            </label>

            <input
              type="password"
              id="newPassword"
              placeholder="Enter new password"
              value={newPassword}
              onChange={(event) =>
                setNewPassword(event.target.value)
              }
              minLength="8"
              required
            />
          </div>

          <div className="login-form-group">
            <label htmlFor="confirmPassword">
              Confirm New Password
            </label>

            <input
              type="password"
              id="confirmPassword"
              placeholder="Confirm new password"
              value={confirmPassword}
              onChange={(event) =>
                setConfirmPassword(
                  event.target.value
                )
              }
              minLength="8"
              required
            />
          </div>

          <button
            type="submit"
            className="login-submit-btn"
            disabled={isUpdating}
          >
            {isUpdating
              ? 'Updating...'
              : 'Update Password'}
          </button>

          {message && (
            <p className="login-message">{message}</p>
          )}
        </form>
      </div>
    </main>
  );
}


export default ResetPassword;
