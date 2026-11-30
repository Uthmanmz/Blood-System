import {
  useEffect,
  useState,
} from 'react';

import {
  useNavigate,
} from 'react-router';

import DonorSidebar
  from '../components/DonorSidebar';

import {
  getDonorCalls,
} from '../services/donationCallsApi';

import '../styles/donorDashboard.css';
import '../styles/newPages.css';
import '../styles/confirmDialog.css';


/*
 * A month is all the donor is asked for, so the last day of that month is
 * used as the donation date: it is the strictest reading, and it cannot let
 * someone book slightly before their 180 days are really up.
 */
function lastDayOfMonth(value) {
  const [year, month] = String(value)
    .split('-')
    .map(Number);

  if (!year || !month) {
    return null;
  }

  return new Date(year, month, 0);
}


function currentMonth() {
  const now = new Date();

  return (
    `${now.getFullYear()}-` +
    String(now.getMonth() + 1).padStart(
      2,
      '0'
    )
  );
}


function readableDate(value) {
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


function DonorCalls() {
  const navigate = useNavigate();

  function openRespondGate(call) {
    setRespondCall(call);
    setHasDonated(null);
    setLastDonationMonth('');
    setGateMessage('');
  }


  function closeRespondGate() {
    setRespondCall(null);
    setGateMessage('');
  }


  function continueToBooking() {
    if (!respondCall) {
      return;
    }

    if (hasDonated === null) {
      setGateMessage(
        'Please answer the question before continuing.'
      );

      return;
    }

    if (hasDonated === 'no') {
      navigate(
        `/schedule-donation?call=${respondCall.id}`
      );

      return;
    }

    if (!lastDonationMonth) {
      setGateMessage(
        'Please choose the month of your last donation.'
      );

      return;
    }

    const lastDonation =
      lastDayOfMonth(lastDonationMonth);

    if (!lastDonation) {
      setGateMessage(
        'That month could not be read. Please choose it again.'
      );

      return;
    }

    const eligibleFrom = new Date(
      lastDonation
    );

    eligibleFrom.setDate(
      eligibleFrom.getDate() + 180
    );

    const today = new Date();
    today.setHours(0, 0, 0, 0);

    if (eligibleFrom > today) {
      setGateMessage(
        'You can donate again from ' +
          eligibleFrom.toLocaleDateString(
            undefined,
            {
              day: 'numeric',
              month: 'long',
              year: 'numeric',
            }
          ) +
          ', which is 180 days after your last donation.'
      );

      return;
    }

    navigate(
      `/schedule-donation?call=${respondCall.id}`
    );
  }

  const [respondCall, setRespondCall] =
    useState(null);

  const [hasDonated, setHasDonated] =
    useState(null);

  const [
    lastDonationMonth,
    setLastDonationMonth,
  ] = useState('');

  const [gateMessage, setGateMessage] =
    useState('');

  const [calls, setCalls] =
    useState([]);

  const [eligibility, setEligibility] =
    useState(null);

  const [bloodGroup, setBloodGroup] =
    useState('');

  const [loading, setLoading] =
    useState(true);

  const [message, setMessage] =
    useState('');


  useEffect(() => {
    let active = true;

    async function load() {
      try {
        const response =
          await getDonorCalls();

        if (!active) {
          return;
        }

        setCalls(
          response.data.calls || []
        );

        setBloodGroup(
          response.data.donor_blood_group
        );

        setEligibility(
          response.data.eligibility
        );
      } catch (error) {
        if (active) {
          setMessage(error.message);
        }
      } finally {
        if (active) {
          setLoading(false);
        }
      }
    }

    load();

    return () => {
      active = false;
    };
  }, []);


  return (
    <main className="donor-dashboard">
      <DonorSidebar />

      <section className="donor-main">
        <h1>
          Calls for Donation
        </h1>

        <p>
          Open appeals a{' '}
          {bloodGroup || 'donor'} can
          respond to. Booking an
          appointment places you
          directly against the
          hospital's call.
        </p>

        {message && (
          <p
            className="application-message"
            role="status"
          >
            {message}
          </p>
        )}

        {eligibility &&
          !eligibility.eligible && (
          <p
            className="application-message"
            role="status"
          >
            {eligibility.reason}. You
            can still record your
            interest, but you cannot
            book until then.
          </p>
        )}

        {loading ? (
          <p>
            Loading calls...
          </p>
        ) : calls.length === 0 ? (
          <p className="workspace-empty">
            No open call currently
            matches your blood group.
            We will email you when one
            is posted.
          </p>
        ) : (
          <div className="workspace-grid">

            {calls.map((call) => (
              <article
                className="workspace-card"
                key={call.id}
              >
                <p>
                  <strong>
                    {call.blood_group}
                  </strong>
                  {' · '}
                  {call.urgency}
                </p>

                <p>
                  {call.hospital_name}
                </p>

                <p>
                  {call.city}
                  {' · '}
                  {call.units_needed}
                  {' unit'}
                  {call.units_needed === 1
                    ? ''
                    : 's'}
                  {' needed'}
                </p>

                <p>
                  Closes{' '}
                  {readableDate(
                    call.closes_at
                  )}
                </p>

                <p>
                  {call.booked_count}
                  {' donor'}
                  {call.booked_count === 1
                    ? ''
                    : 's'}
                  {' booked'}
                </p>

                {call.already_booked ? (
                  <p>
                    <span className="status-badge">
                      Already booked
                    </span>
                  </p>
                ) : !call.eligible ? (
                  <p>
                    <span className="status-badge">
                      Eligible on{' '}
                      {readableDate(
                        call.next_eligible_date
                      )}
                    </span>
                  </p>
                ) : call.fully_booked ? (
                  <p>
                    <span className="status-badge">
                      Fully booked
                    </span>
                  </p>
                ) : (
                  <button
                    type="button"
                    className="application-button"
                    onClick={() =>
                      openRespondGate(call)
                    }
                  >
                    Respond
                  </button>
                )}

              </article>
            ))}

          </div>
        )}
      </section>


      {respondCall && (
        <div
          className="confirm-backdrop"
          onClick={closeRespondGate}
        >
          <div
            className="confirm-dialog"
            role="dialog"
            aria-modal="true"
            aria-labelledby="donor-question-title"
            onClick={(event) =>
              event.stopPropagation()
            }
          >
            <h2
              className="confirm-dialog-title"
              id="donor-question-title"
            >
              Before you respond
            </h2>

            <p className="confirm-dialog-message">
              {respondCall.hospital_name}
              {' needs '}
              {respondCall.blood_group}
              {' blood. A donor can give again 180 days '}
              (about six months) after a donation.
            </p>


            <fieldset className="donor-question">
              <legend>
                Have you ever donated blood
                before?
              </legend>

              <label>
                <input
                  type="radio"
                  name="hasDonated"
                  checked={hasDonated === 'yes'}
                  onChange={() => {
                    setHasDonated('yes');
                    setGateMessage('');
                  }}
                />

                Yes
              </label>

              <label>
                <input
                  type="radio"
                  name="hasDonated"
                  checked={hasDonated === 'no'}
                  onChange={() => {
                    setHasDonated('no');
                    setGateMessage('');
                  }}
                />

                No
              </label>
            </fieldset>


            {hasDonated === 'yes' && (
              <label className="application-field">
                Which month was your last
                donation?

                <input
                  type="month"
                  value={lastDonationMonth}
                  max={currentMonth()}
                  onChange={(event) => {
                    setLastDonationMonth(
                      event.target.value
                    );

                    setGateMessage('');
                  }}
                />
              </label>
            )}


            {gateMessage && (
              <p
                className="application-message"
                role="alert"
              >
                {gateMessage}
              </p>
            )}


            <div className="confirm-dialog-actions">
              <button
                className="confirm-dialog-cancel"
                type="button"
                onClick={closeRespondGate}
              >
                Cancel
              </button>

              <button
                className="confirm-dialog-confirm"
                type="button"
                onClick={continueToBooking}
              >
                Continue
              </button>
            </div>
          </div>
        </div>
      )}
    </main>
  );
}


export default DonorCalls;
