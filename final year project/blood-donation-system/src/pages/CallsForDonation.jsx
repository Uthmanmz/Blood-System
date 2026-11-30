import {
  useEffect,
  useState,
} from 'react';

import { Link } from 'react-router';

import {
  getPublicCalls,
} from '../services/donationCallsApi';

import {
  getCurrentUser,
} from '../services/authApi';

import '../styles/calls.css';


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


function daysLeft(value) {
  const closing = new Date(
    String(value).replace(' ', 'T')
  );

  if (Number.isNaN(closing.getTime())) {
    return null;
  }

  const days = Math.ceil(
    (closing.getTime() - Date.now()) /
      (1000 * 60 * 60 * 24)
  );

  if (days <= 0) {
    return 'Closes today';
  }

  return days === 1
    ? '1 day left'
    : `${days} days left`;
}


function CallsForDonation() {
  const [calls, setCalls] =
    useState([]);

  const [loading, setLoading] =
    useState(true);

  const [message, setMessage] =
    useState('');

  const [user, setUser] =
    useState(null);

  const [filters, setFilters] =
    useState({
      blood_group: '',
      city: '',
    });


  useEffect(() => {
    let active = true;

    getCurrentUser()
      .then((response) => {
        if (active) {
          setUser(response.data.user);
        }
      })
      .catch(() => {
        if (active) {
          setUser(null);
        }
      });

    return () => {
      active = false;
    };
  }, []);


  useEffect(() => {
    let active = true;

    async function load() {
      try {
        setLoading(true);
        setMessage('');

        const response =
          await getPublicCalls(filters);

        if (active) {
          setCalls(
            response.data.calls || []
          );
        }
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
  }, [filters]);


  const isDonor =
    user?.role === 'donor';


  return (
    <main className="calls-page">

      <header className="calls-hero">
        <p className="calls-eyebrow">
          CALLS FOR DONATION
        </p>

        <h1>
          Hospitals asking for blood today
        </h1>

        <p>
          Each call below is an open
          appeal from an approved Kano
          hospital. Donors whose blood
          group is compatible are
          emailed when a call is posted.
        </p>
      </header>


      <div className="calls-filters">

        <label>
          Blood group

          <select
            value={filters.blood_group}
            onChange={(event) =>
              setFilters((current) => ({
                ...current,
                blood_group:
                  event.target.value,
              }))
            }
          >
            <option value="">
              Any group
            </option>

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
          City

          <input
            value={filters.city}
            placeholder="e.g. Kano"
            onChange={(event) =>
              setFilters((current) => ({
                ...current,
                city: event.target.value,
              }))
            }
          />
        </label>

      </div>


      {message && (
        <p
          className="calls-message"
          role="status"
        >
          {message}
        </p>
      )}


      {loading ? (
        <p>
          Loading calls...
        </p>
      ) : calls.length === 0 ? (
        <p className="calls-empty">
          No open call matches these
          filters right now. Check back
          later, or register as a donor
          so we can email you when your
          blood group is needed.
        </p>
      ) : (
        <div className="calls-grid">

          {calls.map((call) => {
            const remaining =
              daysLeft(call.closes_at);

            return (
              <article
                className="call-card"
                key={call.id}
              >
                <span
                  className={
                    call.urgency === 'Urgent'
                      ? 'call-badge call-badge--urgent'
                      : 'call-badge'
                  }
                >
                  {call.urgency}
                </span>

                <h2>
                  {call.blood_group}
                </h2>

                <p className="call-card-hospital">
                  {call.hospital_name}
                </p>

                <p className="call-card-meta">
                  {call.city}
                  {' · '}
                  {call.units_needed}
                  {' unit'}
                  {call.units_needed === 1
                    ? ''
                    : 's'}
                  {' needed'}
                </p>

                <div
                  className="call-progress"
                  aria-hidden="true"
                >
                  <span
                    style={{
                      width: `${
                        call.units_needed > 0
                          ? Math.min(
                              100,
                              Math.round(
                                (call.units_fulfilled /
                                  call.units_needed) *
                                  100
                              )
                            )
                          : 0
                      }%`,
                    }}
                  />
                </div>

                <p className="call-card-meta">
                  {call.units_fulfilled}
                  {' collected · closes '}
                  {readableDate(
                    call.closes_at
                  )}
                  {remaining
                    ? ` (${remaining})`
                    : ''}
                </p>

                {isDonor && (
                  <Link
                    className="application-button"
                    to="/donor-calls"
                  >
                    Respond
                  </Link>
                )}

              </article>
            );
          })}

        </div>
      )}


      {!isDonor && (
        <div className="calls-cta">
          <p>
            Only registered donors can
            respond to a call. Register
            once and we will tell you
            when your blood group is
            needed.
          </p>

          <Link to="/become-donor">
            Register as a donor
          </Link>
        </div>
      )}

    </main>
  );
}


export default CallsForDonation;
