import {
  useEffect,
  useState,
} from 'react';

import HospitalAdminNav
  from '../components/HospitalAdminNav';

import PersonnelSidebar
  from '../components/PersonnelSideBar';

import ConfirmDialog
  from '../components/ConfirmDialog';

import {
  getHospitalDonationCalls,
  createDonationCall,
  closeDonationCall,
} from '../services/donationCallsApi';

import '../styles/newPages.css';


const BLOOD_GROUPS = [
  'A+',
  'A-',
  'B+',
  'B-',
  'AB+',
  'AB-',
  'O+',
  'O-',
];


function pad(value) {
  return String(value).padStart(2, '0');
}


/*
 * datetime-local expects local time, so the value is built from the local
 * getters rather than toISOString(), which would shift the date by the
 * server's UTC offset.
 */
function defaultClosingDate() {
  const date = new Date();

  date.setDate(date.getDate() + 14);

  return (
    `${date.getFullYear()}-` +
    `${pad(date.getMonth() + 1)}-` +
    `${pad(date.getDate())}T` +
    `${pad(date.getHours())}:` +
    `${pad(date.getMinutes())}`
  );
}


function readableDate(value) {
  if (!value) {
    return '—';
  }

  const date = new Date(
    String(value).replace(' ', 'T')
  );

  if (Number.isNaN(date.getTime())) {
    return value;
  }

  return date.toLocaleDateString(
    undefined,
    {
      day: 'numeric',
      month: 'short',
      year: 'numeric',
    }
  );
}


function HospitalCalls({ personnel = false }) {
  const [calls, setCalls] =
    useState([]);

  const [loading, setLoading] =
    useState(true);

  const [message, setMessage] =
    useState('');

  const [submitting, setSubmitting] =
    useState(false);

  const [closing, setClosing] =
    useState(false);

  const [pendingClose, setPendingClose] =
    useState(null);

  const [form, setForm] = useState({
    blood_group: 'O+',
    units_needed: 1,
    urgency: 'Routine',
    closes_at: defaultClosingDate(),
  });


  useEffect(() => {
    loadCalls();
  }, []);


  async function loadCalls() {
    try {
      setLoading(true);

      const response =
        await getHospitalDonationCalls();

      setCalls(
        response.data.calls || []
      );
    } catch (error) {
      setMessage(error.message);
    } finally {
      setLoading(false);
    }
  }


  function updateField(field, value) {
    setForm((current) => ({
      ...current,
      [field]: value,
    }));
  }


  async function handleSubmit(event) {
    event.preventDefault();

    try {
      setSubmitting(true);
      setMessage('');

      const response =
        await createDonationCall({
          blood_group: form.blood_group,
          units_needed:
            Number(form.units_needed),
          urgency: form.urgency,
          closes_at: form.closes_at,
        });

      if (response.data.created) {
        const notified =
          Number(response.data.notified) || 0;

        setMessage(
          notified > 0
            ? `Call created. ${notified} compatible donor${notified === 1 ? '' : 's'} will be notified by email.`
            : 'Call created. No compatible donor is currently eligible, so no invitations were sent.'
        );
      } else {
        setMessage(
          'An open call for this blood group already exists. Close it before posting another.'
        );
      }

      await loadCalls();
    } catch (error) {
      setMessage(error.message);
    } finally {
      setSubmitting(false);
    }
  }


  async function handleCloseConfirmed() {
    if (!pendingClose) {
      return;
    }

    try {
      setClosing(true);

      const response =
        await closeDonationCall(
          pendingClose.call.id,
          pendingClose.status
        );

      setMessage(response.message);

      await loadCalls();
    } catch (error) {
      setMessage(error.message);
    } finally {
      setClosing(false);
      setPendingClose(null);
    }
  }


  const openCalls = calls.filter(
    (call) => call.status === 'Open'
  );

  const unitsNeeded = openCalls.reduce(
    (total, call) =>
      total + call.units_needed,
    0
  );

  const unitsFulfilled = openCalls.reduce(
    (total, call) =>
      total + call.units_fulfilled,
    0
  );

  const bookings = openCalls.reduce(
    (total, call) =>
      total + call.booked_count,
    0
  );

  const emailsSent = calls.reduce(
    (total, call) =>
      total + call.emails_sent,
    0
  );

  const emailsFailed = calls.reduce(
    (total, call) =>
      total + call.emails_failed,
    0
  );


  return (
    <main
      className={
        personnel
          ? 'personnel-layout'
          : 'workspace-page'
      }
    >

      {!personnel && (
        <header className="workspace-header">
          <div>
            <span className="workspace-label">
              HOSPITAL ADMINISTRATION
            </span>

            <h1>
              Calls for Donation
            </h1>

            <p>
              Post an appeal for a blood
              group. Compatible, eligible
              donors are emailed once.
            </p>
          </div>
        </header>
      )}


      {personnel
        ? <PersonnelSidebar />
        : <HospitalAdminNav />}


      <section
        className={
          personnel
            ? 'personnel-main'
            : 'workspace-content'
        }
      >
        {personnel && (
          <>
            <h1>
              Calls for Donation
            </h1>

            <p>
              Post an appeal for a blood
              group at your hospital.
              Compatible, eligible donors
              are emailed once.
            </p>
          </>
        )}

        {message && (
          <p
            className="application-message"
            role="status"
          >
            {message}
          </p>
        )}


        <div className="workspace-grid">

          {[
            ['Open calls', openCalls.length],
            ['Units needed', unitsNeeded],
            ['Units collected', unitsFulfilled],
            ['Booked donors', bookings],
            ['Invitations sent', emailsSent],
            ['Invitations failed', emailsFailed],
          ].map(
            ([label, value]) => (
              <article
                className="workspace-card"
                key={label}
              >
                <p>
                  {label}
                </p>

                <strong>
                  {value}
                </strong>
              </article>
            )
          )}

        </div>


        <section className="management-section">

          <div className="management-heading">
            <div>
              <h2>
                Post a call
              </h2>

              <p>
                One open call per blood
                group. A new one is
                blocked while another is
                open.
              </p>
            </div>
          </div>


          <form
            className="management-form"
            onSubmit={handleSubmit}
          >

            <label>
              Blood Group *

              <select
                value={form.blood_group}
                onChange={(event) =>
                  updateField(
                    'blood_group',
                    event.target.value
                  )
                }
                required
              >
                {BLOOD_GROUPS.map(
                  (group) => (
                    <option
                      key={group}
                      value={group}
                    >
                      {group}
                    </option>
                  )
                )}
              </select>
            </label>


            <label>
              Units Needed *

              <input
                type="number"
                min="1"
                max="20"
                value={form.units_needed}
                onChange={(event) =>
                  updateField(
                    'units_needed',
                    event.target.value
                  )
                }
                required
              />
            </label>


            <label>
              Urgency *

              <select
                value={form.urgency}
                onChange={(event) =>
                  updateField(
                    'urgency',
                    event.target.value
                  )
                }
              >
                <option value="Routine">
                  Routine
                </option>

                <option value="Urgent">
                  Urgent
                </option>
              </select>
            </label>


            <label>
              Closes On *

              <input
                type="datetime-local"
                value={form.closes_at}
                onChange={(event) =>
                  updateField(
                    'closes_at',
                    event.target.value
                  )
                }
                required
              />
            </label>


            <button
              type="submit"
              className="application-button"
              disabled={submitting}
            >
              {submitting
                ? 'Posting...'
                : 'Post call'}
            </button>

          </form>

        </section>


        <section className="workspace-panel">

          <div className="management-heading">

            <div>
              <h2>
                Your calls
              </h2>

              <p>
                Total: {calls.length}
              </p>
            </div>

          </div>


          {loading ? (
            <p>
              Loading calls...
            </p>
          ) : calls.length === 0 ? (
            <p className="workspace-empty">
              No calls posted yet.
            </p>
          ) : (
            <div className="management-table-wrapper">

              <table className="management-table">

                <thead>
                  <tr>
                    <th>Blood</th>
                    <th>Needed</th>
                    <th>Collected</th>
                    <th>Booked</th>
                    <th>Urgency</th>
                    <th>Status</th>
                    <th>Closes</th>
                    <th>Emails</th>
                    <th>Actions</th>
                  </tr>
                </thead>


                <tbody>

                  {calls.map(
                    (call) => (
                      <tr key={call.id}>

                        <td>
                          <strong>
                            {call.blood_group}
                          </strong>
                        </td>

                        <td>
                          {call.units_needed}
                        </td>

                        <td>
                          {call.units_fulfilled}
                        </td>

                        <td>
                          {call.booked_count}
                        </td>

                        <td>
                          {call.urgency}
                        </td>

                        <td>
                          <span className="status-badge">
                            {call.status}
                          </span>
                        </td>

                        <td>
                          {readableDate(
                            call.closes_at
                          )}
                        </td>

                        <td>
                          {call.emails_sent} sent
                          {' / '}
                          {call.emails_pending} queued
                          {' / '}
                          {call.emails_failed} failed
                        </td>

                        <td>
                          {call.status === 'Open' ? (
                            <div className="management-actions">

                              <button
                                type="button"
                                onClick={() =>
                                  setPendingClose({
                                    call,
                                    status:
                                      'Fulfilled',
                                  })
                                }
                              >
                                Mark fulfilled
                              </button>

                              <button
                                type="button"
                                onClick={() =>
                                  setPendingClose({
                                    call,
                                    status:
                                      'Cancelled',
                                  })
                                }
                              >
                                Cancel
                              </button>

                            </div>
                          ) : (
                            '—'
                          )}
                        </td>

                      </tr>
                    )
                  )}

                </tbody>

              </table>

            </div>
          )}

        </section>

      </section>


      <ConfirmDialog
        open={pendingClose !== null}
        title={
          pendingClose?.status ===
          'Cancelled'
            ? 'Cancel this call?'
            : 'Mark this call fulfilled?'
        }
        message={
          pendingClose?.status ===
          'Cancelled'
            ? 'The call leaves the public page immediately and stops accepting bookings.'
            : 'The call closes now. Donors who already booked keep their appointments.'
        }
        details={
          pendingClose
            ? [
                [
                  'Blood group',
                  pendingClose.call.blood_group,
                ],
                [
                  'Units needed',
                  String(
                    pendingClose.call
                      .units_needed
                  ),
                ],
                [
                  'Units collected',
                  String(
                    pendingClose.call
                      .units_fulfilled
                  ),
                ],
              ]
            : []
        }
        confirmLabel={
          pendingClose?.status ===
          'Cancelled'
            ? 'Yes, cancel call'
            : 'Yes, mark fulfilled'
        }
        cancelLabel="No, go back"
        busy={closing}
        onConfirm={handleCloseConfirmed}
        onCancel={() => setPendingClose(null)}
      />

    </main>
  );
}


export function PersonnelCalls() {
  return <HospitalCalls personnel />;
}


export default HospitalCalls;
