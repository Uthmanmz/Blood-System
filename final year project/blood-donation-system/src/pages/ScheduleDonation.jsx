import {
  useEffect,
  useState,
} from 'react';

import {
  Link,
  useLocation,
} from 'react-router';

import DonorSidebar from '../components/DonorSidebar';
import ConfirmDialog from '../components/ConfirmDialog';

import {
  getDonorProfile,
} from '../services/donorApi';

import {
  getDonationCall,
} from '../services/donationCallsApi';

import {
  getMyAppointments,
  bookDonationAppointment,
  cancelMyAppointment,
} from '../services/appointmentApi';

import '../styles/donorDashboard.css';
import '../styles/newPages.css';


function localToday() {
  const now = new Date();

  return [
    now.getFullYear(),
    String(
      now.getMonth() + 1
    ).padStart(2, '0'),
    String(
      now.getDate()
    ).padStart(2, '0'),
  ].join('-');
}


function ScheduleDonation() {
  const { search } = useLocation();

  const callId =
    Number(
      new URLSearchParams(search).get(
        'call'
      )
    ) || 0;

  const [donationCall, setDonationCall] =
    useState(null);

  const [donor, setDonor] =
    useState(null);

  const [appointments, setAppointments] =
    useState([]);

  const [date, setDate] =
    useState('');

  const [time, setTime] =
    useState('');

  const [note, setNote] =
    useState('');

  const [
    deliveryChannel,
    setDeliveryChannel,
  ] = useState('Both');

  const [loading, setLoading] =
    useState(true);

  const [saving, setSaving] =
    useState(false);

  const [message, setMessage] =
    useState('');

  const [pendingBooking, setPendingBooking] =
    useState(null);


  useEffect(() => {
    loadPage();
  }, [callId]);


  async function loadPage() {
    try {
      setLoading(true);
      setMessage('');

      const [
        profileResponse,
        appointmentsResponse,
        callResponse,
      ] = await Promise.all([
        getDonorProfile(),
        getMyAppointments(),
        callId > 0
          ? getDonationCall(callId)
          : Promise.resolve(null),
      ]);

      setDonor(
        profileResponse.data.donor
      );

      setAppointments(
        appointmentsResponse.data
          .appointments || []
      );

      setDonationCall(
        callResponse?.data?.call || null
      );
    } catch (error) {
      setMessage(error.message);
    } finally {
      setLoading(false);
    }
  }


  function handleSubmit(event) {
    event.preventDefault();

    if (saving) {
      return;
    }

    setPendingBooking({
      appointment_date: date,
      appointment_time: time,
      note,
      delivery_channel:
        deliveryChannel,
      donation_call_id: callId,
    });
  }


  async function submitBooking() {
    if (!pendingBooking) {
      return;
    }

    try {
      setSaving(true);
      setMessage('');

      await bookDonationAppointment(
        pendingBooking
      );

      setDate('');
      setTime('');
      setNote('');

      await loadPage();

      setMessage(
        'Appointment booked successfully.'
      );
    } catch (error) {
      setMessage(error.message);
    } finally {
      setSaving(false);
      setPendingBooking(null);
    }
  }


  async function cancelAppointment(
    appointment
  ) {
    const confirmed =
      window.confirm(
        `Cancel your appointment on ${appointment.appointment_date} at ${appointment.appointment_time}?`
      );

    if (!confirmed) {
      return;
    }

    try {
      setSaving(true);
      setMessage('');

      await cancelMyAppointment(
        appointment.id
      );

      await loadPage();

      setMessage(
        'Appointment cancelled successfully.'
      );
    } catch (error) {
      setMessage(error.message);
    } finally {
      setSaving(false);
    }
  }


  const canBook =
    Boolean(donor) &&
    Boolean(donationCall) &&
    donationCall.accepting_bookings ===
      true;


  return (
    <main className="donor-dashboard">
      <DonorSidebar />

      <section className="donor-main">
        <h1>
          Book a Donation Appointment
        </h1>

        <p>
          Appointments are available
          between 7:00 AM and 10:00 PM.
        </p>

        {message && (
          <p
            className="application-message"
            role="status"
          >
            {message}
          </p>
        )}

        {loading ? (
          <p>Loading appointments...</p>
        ) : !donor ? (
          <p>
            Donor profile unavailable.
          </p>
        ) : (
          <>
            <section className="workspace-panel">
              <p>
                Donor:{' '}
                <strong>
                  {donor.full_name}
                </strong>
              </p>

              <p>
                Blood Group:{' '}
                <strong>
                  {donor.blood_group}
                </strong>
              </p>

              {donationCall && (
                <div className="workspace-panel">
                  <h2>
                    Responding to a call
                  </h2>

                  <p>
                    <strong>
                      {donationCall.blood_group}
                    </strong>
                    {' blood needed at '}
                    <strong>
                      {donationCall.hospital_name}
                    </strong>
                  </p>

                  <p>
                    {donationCall.city}
                    {' · '}
                    {donationCall.units_needed}
                    {' unit'}
                    {donationCall.units_needed ===
                    1
                      ? ''
                      : 's'}
                    {' needed · closes '}
                    {String(
                      donationCall.closes_at
                    ).slice(0, 10)}
                  </p>
                </div>
              )}

              <form onSubmit={handleSubmit}>
                <fieldset
                  disabled={
                    !canBook || saving
                  }
                >
                  <div className="application-grid">
                    <label className="application-field">
                      Appointment Date

                      <input
                        type="date"
                        min={localToday()}
                        value={date}
                        onChange={(event) =>
                          setDate(
                            event.target.value
                          )
                        }
                        required
                      />
                    </label>

                    <label className="application-field">
                      Appointment Time

                      <input
                        type="time"
                        min="07:00"
                        max="22:00"
                        step="60"
                        value={time}
                        onChange={(event) =>
                          setTime(
                            event.target.value
                          )
                        }
                        required
                      />

                      <small>
                        Select a time from
                        07:00 to 22:00.
                      </small>
                    </label>

                    <label className="application-field">
                      Notification Channel

                      <select
                        value={
                          deliveryChannel
                        }
                        onChange={(event) =>
                          setDeliveryChannel(
                            event.target.value
                          )
                        }
                      >
                        <option value="Email">
                          Email
                        </option>

                        <option value="SMS">
                          SMS
                        </option>

                        <option value="Both">
                          Email & SMS
                        </option>
                      </select>
                    </label>
                  </div>

                  <label className="application-field">
                    Additional Note

                    <textarea
                      rows={3}
                      value={note}
                      onChange={(event) =>
                        setNote(
                          event.target.value
                        )
                      }
                    />
                  </label>

                  <button
                    className="application-button"
                    type="submit"
                  >
                    {saving
                      ? 'Booking...'
                      : 'Book Appointment'}
                  </button>
                </fieldset>
              </form>

              {!canBook && (
                <p
                  className="application-message"
                  role="alert"
                >
                  {donationCall
                    ? 'This call is no longer open, so it cannot be booked.'
                    : 'Appointments must be made from an open call for donation.'}

                  {!donationCall && (
                    <>
                      {' '}
                      <Link to="/donor-calls">
                        Find a call to respond to
                      </Link>
                      .
                    </>
                  )}
                </p>
              )}
            </section>

            <section className="workspace-panel management-section">
              <h2>My Appointments</h2>

              {appointments.length === 0 ? (
                <p className="workspace-empty">
                  No appointments booked
                  yet.
                </p>
              ) : (
                <div className="management-table-wrapper">
                  <table className="management-table">
                    <thead>
                      <tr>
                        <th>Date</th>
                        <th>Time</th>
                        <th>Hospital</th>
                        <th>Status</th>
                        <th>Action</th>
                      </tr>
                    </thead>

                    <tbody>
                      {appointments.map(
                        (appointment) => {
                          const appointmentTime =
                            new Date(
                              `${appointment.appointment_date}T${appointment.appointment_time}`
                            );

                          const future =
                            !Number.isNaN(
                              appointmentTime.getTime()
                            ) &&
                            appointmentTime >
                              new Date();

                          const canCancel =
                            appointment.status ===
                              'Scheduled' &&
                            future;

                          return (
                            <tr
                              key={
                                appointment.id
                              }
                            >
                              <td>
                                {
                                  appointment.appointment_date
                                }
                              </td>

                              <td>
                                {
                                  appointment.appointment_time
                                }
                              </td>

                              <td>
                                {
                                  appointment.hospital_name
                                }
                              </td>

                              <td>
                                <span
                                  className={`status-badge status-badge--${appointment.status
                                    .toLowerCase()
                                    .replaceAll(
                                      ' ',
                                      '-'
                                    )}`}
                                >
                                  {
                                    appointment.status
                                  }
                                </span>
                              </td>

                              <td>
                                {canCancel ? (
                                  <button
                                    className="secondary-button"
                                    type="button"
                                    disabled={
                                      saving
                                    }
                                    onClick={() =>
                                      cancelAppointment(
                                        appointment
                                      )
                                    }
                                  >
                                    Cancel Appointment
                                  </button>
                                ) : (
                                  'No action available'
                                )}
                              </td>
                            </tr>
                          );
                        }
                      )}
                    </tbody>
                  </table>
                </div>
              )}
            </section>
          </>
        )}
      </section>


      <ConfirmDialog
        open={Boolean(pendingBooking)}
        title="Book Donation Appointment?"
        message="Do you wish to submit this appointment booking? Please check the details below before you continue."
        busy={saving}
        details={
          pendingBooking
            ? [
                [
                  'Donor',
                  donor?.full_name || '—',
                ],

                [
                  'Hospital',
                  donationCall
                    ?.hospital_name || '—',
                ],

                [
                  'Blood group',
                  donationCall
                    ?.blood_group || '—',
                ],

                [
                  'Date',
                  pendingBooking
                    .appointment_date,
                ],

                [
                  'Time',
                  pendingBooking
                    .appointment_time,
                ],

                [
                  'Notification',
                  pendingBooking
                    .delivery_channel,
                ],
              ]
            : []
        }
        onConfirm={submitBooking}
        onCancel={() =>
          setPendingBooking(null)
        }
      />

    </main>
  );
}

export default ScheduleDonation;