import { useState } from 'react';
import { Link } from 'react-router';

import { apiPost } from '../services/api';

import '../styles/newPages.css';

function BecomeDonor() {
  const [submitting, setSubmitting] =
    useState(false);

  const [message, setMessage] = useState('');
  const [success, setSuccess] = useState(false);

  async function handleSubmit(event) {
    event.preventDefault();

    setMessage('');
    setSuccess(false);

    const form = event.currentTarget;
    const values = new FormData(form);

    const password = values.get('password');
    const confirmPassword =
      values.get('confirmPassword');

    if (password !== confirmPassword) {
      setMessage('Passwords do not match.');
      return;
    }

    const payload = {
      full_name: values
        .get('fullName')
        .trim(),

      email: values
        .get('email')
        .trim(),

      phone: values
        .get('phone')
        .trim(),

      password,

      gender: values.get('gender'),

      date_of_birth:
        values.get('dateOfBirth'),

      blood_group:
        values.get('bloodGroup'),

      genotype:
        values.get('genotype'),

      address: values
        .get('address')
        .trim(),

      available_for_donation:
        values.get('available') === 'on',
    };

    try {
      setSubmitting(true);

      const result = await apiPost(
        '/donors/register.php',
        payload
      );

      setSuccess(true);

      setMessage(
        result.message ||
          'Donor registered successfully.'
      );

      form.reset();
    } catch (error) {
      setSuccess(false);

      setMessage(
        error.message ||
          'Unable to create donor account.'
      );
    } finally {
      setSubmitting(false);
    }
  }

  return (
    <main className="application-page">
      <div className="application-container">
        <header className="application-heading">
          <p className="workspace-label">
            DONOR REGISTRATION
          </p>

          <h1>Become a Donor</h1>

          <p>
            Create a donor account. When a
            hospital posts a call for your blood
            group, you will be notified and can
            book a donation at that hospital.
          </p>
        </header>

        <form
          className="application-form"
          onSubmit={handleSubmit}
        >
          <div className="application-grid">
            <label className="application-field">
              Full Name

              <input
                name="fullName"
                type="text"
                required
              />
            </label>

            <label className="application-field">
              Email Address

              <input
                name="email"
                type="email"
                required
              />
            </label>

            <label className="application-field">
              Phone Number

              <input
                name="phone"
                type="tel"
                required
              />
            </label>

            <label className="application-field">
              Date of Birth

              <input
                name="dateOfBirth"
                type="date"
                required
              />
            </label>

            <label className="application-field">
              Gender

              <select
                name="gender"
                className="organisation-select"
                required
              >
                <option value="">
                  Select Gender
                </option>

                <option value="Male">
                  Male
                </option>

                <option value="Female">
                  Female
                </option>
              </select>
            </label>

            <label className="application-field">
              Blood Group

              <select
                name="bloodGroup"
                className="organisation-select"
                required
              >
                <option value="">
                  Select Blood Group
                </option>

                {[
                  'A+',
                  'A-',
                  'B+',
                  'B-',
                  'AB+',
                  'AB-',
                  'O+',
                  'O-',
                ].map((group) => (
                  <option
                    key={group}
                    value={group}
                  >
                    {group}
                  </option>
                ))}
              </select>
            </label>

            <label className="application-field">
              Genotype

              <select
                name="genotype"
                className="organisation-select"
                required
              >
                <option value="">
                  Select Genotype
                </option>

                {[
                  'AA',
                  'AS',
                  'AC',
                  'SS',
                  'SC',
                ].map((genotype) => (
                  <option
                    key={genotype}
                    value={genotype}
                  >
                    {genotype}
                  </option>
                ))}
              </select>
            </label>

            <label className="application-field">
              Password

              <input
                name="password"
                type="password"
                minLength={8}
                autoComplete="new-password"
                required
              />
            </label>

            <label className="application-field">
              Confirm Password

              <input
                name="confirmPassword"
                type="password"
                minLength={8}
                autoComplete="new-password"
                required
              />
            </label>
          </div>

          <label className="application-field">
            Address

            <textarea
              name="address"
              rows={3}
              required
            />
          </label>

          <fieldset className="permission-options">
            <legend>
              Donation Availability
            </legend>

            <label>
              <input
                name="available"
                type="checkbox"
                defaultChecked
              />

              I am available to be contacted
              about donating blood.
            </label>
          </fieldset>

          <p>
            Availability indicates your
            willingness to donate. Medical
            eligibility is determined separately
            by the hospital when you attend.
          </p>

          <button
            className="application-button"
            type="submit"
            disabled={submitting}
          >
            {submitting
              ? 'Creating Account...'
              : 'Create Donor Account'}
          </button>

          {message && (
            <p
              className="application-message"
              role="status"
            >
              {message}
            </p>
          )}

          {success && (
            <p className="application-links">
              Registration completed. You can
              now sign in to your donor account.
            </p>
          )}

          <p className="application-links">
            Already registered?{' '}

            <Link
              className="secondary-button"
              to="/donor-login"
            >
              Sign In as Donor
            </Link>
          </p>
        </form>
      </div>
    </main>
  );
}

export default BecomeDonor;
