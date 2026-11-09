import {
  useState,
} from 'react';

import {
  Link,
} from 'react-router';

import {
  apiUpload,
} from '../services/api';

import '../styles/newPages.css';


function HospitalRegister() {
  const [message, setMessage] =
    useState('');

  const [success, setSuccess] =
    useState(false);

  const [submitting, setSubmitting] =
    useState(false);


  async function handleSubmit(event) {
    event.preventDefault();

    setMessage('');
    setSuccess(false);

    const form =
      event.currentTarget;

    const values =
      new FormData(form);


    const payload = {
      name:
        values
          .get('hospitalName')
          .trim(),

      registration_number:
        values
          .get('registrationNumber')
          .trim(),

      email:
        values
          .get('hospitalEmail')
          .trim(),

      phone:
        values
          .get('hospitalPhone')
          .trim(),

      address:
        values
          .get('address')
          .trim(),
    };


    if (
      Object.values(payload)
        .some((value) => !value)
    ) {
      setMessage(
        'Please complete every field.'
      );

      return;
    }


    const certificate = values.get(
      'certificate'
    );


    if (
      !(certificate instanceof File) ||
      certificate.size === 0
    ) {
      setMessage(
        'Please attach the hospital identification certificate or license.'
      );

      return;
    }


    if (
      ![
        'image/jpeg',
        'image/png',
      ].includes(certificate.type)
    ) {
      setMessage(
        'The certificate must be a JPG or PNG image.'
      );

      return;
    }


    if (certificate.size > 1024 * 1024) {
      setMessage(
        'The certificate image must be 1MB or smaller.'
      );

      return;
    }


    const formData =
      new FormData();

    Object.entries(payload)
      .forEach(([name, value]) => {
        formData.append(name, value);
      });

    formData.append(
      'certificate',
      certificate
    );


    try {
      setSubmitting(true);

      const response =
        await apiUpload(
          '/hospitals/register.php',
          formData
        );


      setSuccess(true);

      setMessage(
        response.message ||
          'Hospital application submitted successfully.'
      );


      form.reset();

    } catch (error) {
      setSuccess(false);

      setMessage(
        error.message ||
          'Unable to submit hospital application.'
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
            HOSPITAL APPLICATION
          </p>

          <h1>
            Register Your Hospital
          </h1>

          <p>
            Apply to participate in the blood
            donation management network.
            Applications are reviewed by the
            Admin before the
            hospital becomes active.
          </p>

        </header>


        <form
          className="application-form"
          onSubmit={handleSubmit}
          onChange={() => {
            setMessage('');
            setSuccess(false);
          }}
        >

          <div className="application-field">

            <label htmlFor="hospital-name">
              Hospital Name
            </label>

            <input
              id="hospital-name"
              name="hospitalName"
              autoComplete="organization"
              required
            />

          </div>


          <div className="application-field">

            <label htmlFor="hospital-address">
              Hospital Address
            </label>

            <textarea
              id="hospital-address"
              name="address"
              rows={3}
              autoComplete="street-address"
              required
            />

          </div>


          <div className="application-grid">

            <div className="application-field">

              <label htmlFor="hospital-email">
                Hospital Email
              </label>

              <input
                id="hospital-email"
                name="hospitalEmail"
                type="email"
                required
              />

            </div>


            <div className="application-field">

              <label htmlFor="hospital-phone">
                Hospital Phone Number
              </label>

              <input
                id="hospital-phone"
                name="hospitalPhone"
                type="tel"
                required
              />

            </div>

          </div>


          <div className="application-field">

            <label htmlFor="hospital-registration">
              Hospital ID / Registration Number
            </label>

            <input
              id="hospital-registration"
              name="registrationNumber"
              required
            />

          </div>


          <div className="application-field">

            <label htmlFor="hospital-certificate">
              Identification Certificate / License
            </label>

            <input
              id="hospital-certificate"
              name="certificate"
              type="file"
              accept="image/jpeg,image/png"
              required
            />

            <small className="application-hint">
              Upload a clear JPG or PNG image
              (maximum 1MB). The Admin reviews
              it before your hospital is
              approved.
            </small>

          </div>


          <button
            type="submit"
            className="application-button"
            disabled={submitting}
          >
            {submitting
              ? 'Submitting Application...'
              : 'Submit Application'}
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
            <section className="workspace-panel">

              <strong>
                Application Status:
                Pending
              </strong>

              <p>
                Your application has been
                submitted to the Organisation
                Admin for review.
              </p>

              <p>
                Once approved, a temporary
                password and a link to set your
                password will be sent to the
                hospital email address above.
              </p>

            </section>
          )}


          <p className="application-links">

            Already an approved hospital
            administrator?{' '}

            <Link to="/hospital-login">
              Sign In
            </Link>

          </p>

        </form>

      </div>

    </main>
  );
}


export default HospitalRegister;