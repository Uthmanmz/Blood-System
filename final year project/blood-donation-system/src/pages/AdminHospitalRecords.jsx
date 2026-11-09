import { useEffect, useMemo, useState } from 'react';

import AdminSidebar from '../components/AdminSidebar';
import HospitalSelector from '../components/HospitalSelector';

import {
  getHospitalDonors,
} from '../services/donorApi';

import {
  getHospitalAppointments,
} from '../services/appointmentApi';

import {
  getHospitalDonations,
} from '../services/donationApi';

import {
  getInventory,
} from '../services/inventoryApi';

import {
  getHospitalBloodRequests,
} from '../services/bloodRequestApi';

import {
  getHospitalSeekers,
  moderateAccount,
} from '../services/organisationApi';

import '../styles/adminDashboard.css';
import '../styles/newPages.css';


/*
 * Every page below is scoped to one hospital chosen from the selector.
 * The hospital id travels as ?hospital_id= on each request, which the API
 * only honours for an organisation admin.
 */
function AdminRecordsFrame({
  title,
  description,
  hospitalId,
  onHospitalChange,
  message,
  children,
}) {
  return (
    <main className="admin-layout">
      <AdminSidebar />

      <section className="admin-main">
        <h1>{title}</h1>

        <p>{description}</p>

        <div className="management-filters">
          <HospitalSelector
            value={hospitalId}
            onChange={onHospitalChange}
          />
        </div>

        {message && (
          <p className="workspace-notice">{message}</p>
        )}

        {!hospitalId ? (
          <section className="workspace-panel">
            <p className="workspace-empty">
              Select a hospital to view its
              records.
            </p>
          </section>
        ) : (
          children
        )}
      </section>
    </main>
  );
}


function matches(search, values) {
  const query = search.trim().toLowerCase();

  if (!query) {
    return true;
  }

  return values
    .join(' ')
    .toLowerCase()
    .includes(query);
}


function useHospitalRecords(
  hospitalId,
  loader,
  key
) {
  const [records, setRecords] = useState([]);
  const [loading, setLoading] = useState(false);
  const [message, setMessage] = useState('');

  useEffect(() => {
    if (!hospitalId) {
      return undefined;
    }

    let active = true;

    async function load() {
      try {
        setLoading(true);
        setMessage('');

        const response = await loader(hospitalId);

        if (active) {
          setRecords(response.data[key] || []);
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
  }, [hospitalId, loader, key]);

  return {
    records,
    setRecords,
    loading,
    message,
    setMessage,
  };
}


/* =========================================
   DONORS  (view + moderate)
========================================= */

export function AdminDonors() {
  const [hospitalId, setHospitalId] = useState('');
  const [search, setSearch] = useState('');
  const [selected, setSelected] = useState(null);

  const {
    records,
    setRecords,
    loading,
    message,
    setMessage,
  } = useHospitalRecords(
    hospitalId,
    getHospitalDonors,
    'donors'
  );

  const filtered = useMemo(
    () =>
      records.filter((donor) =>
        matches(search, [
          donor.full_name,
          donor.email,
          donor.phone,
          donor.blood_group,
          donor.genotype,
        ])
      ),
    [records, search]
  );

  async function toggleAccount(donor) {
    const next =
      donor.account_status === 'Disabled'
        ? 'Active'
        : 'Disabled';

    const confirmed = window.confirm(
      `${next === 'Disabled' ? 'Disable' : 'Activate'} the account for ${donor.full_name}? A disabled account can no longer sign in.`
    );

    if (!confirmed) {
      return;
    }

    try {
      setMessage('');

      await moderateAccount(
        donor.user_id,
        next
      );

      setRecords((current) =>
        current.map((row) =>
          Number(row.user_id) ===
          Number(donor.user_id)
            ? { ...row, account_status: next }
            : row
        )
      );
    } catch (error) {
      setMessage(error.message);
    }
  }

  return (
    <AdminRecordsFrame
      title="Donors"
      description="Donors registered with the selected hospital."
      hospitalId={hospitalId}
      onHospitalChange={setHospitalId}
      message={message}
    >
      <section className="workspace-panel">
        <div className="management-heading">
          <div>
            <h2>Registered Donors</h2>
            <p>Total: {records.length}</p>
          </div>

          <div className="management-filters">
            <input
              aria-label="Search donors"
              placeholder="Search donor"
              value={search}
              onChange={(event) =>
                setSearch(event.target.value)
              }
            />
          </div>
        </div>

        {loading ? (
          <p>Loading donors...</p>
        ) : filtered.length === 0 ? (
          <p className="workspace-empty">
            No donors registered at this hospital.
          </p>
        ) : (
          <div className="management-table-wrapper">
            <table className="management-table">
              <thead>
                <tr>
                  <th>Name</th>
                  <th>Blood</th>
                  <th>Genotype</th>
                  <th>Contact</th>
                  <th>Phone</th>
                  <th>Availability</th>
                  <th>Status</th>
                  <th>Actions</th>
                </tr>
              </thead>

              <tbody>
                {filtered.map((donor) => (
                  <tr key={donor.donor_id}>
                    <td>
                      <strong>
                        {donor.full_name}
                      </strong>
                    </td>

                    <td>{donor.blood_group}</td>
                    <td>{donor.genotype}</td>

                    <td>{donor.email}</td>

                    <td>{donor.phone}</td>

                    <td>
                      {Number(
                        donor.available_for_donation
                      ) === 1
                        ? 'Available'
                        : 'Not Available'}
                    </td>

                    <td>
                      <span className="status-badge">
                        {donor.account_status}
                      </span>
                    </td>

                    <td>
                      <div className="management-actions">
                        <button
                          type="button"
                          className="secondary-button"
                          onClick={() =>
                            setSelected(donor)
                          }
                        >
                          View
                        </button>

                        <button
                          type="button"
                          className="secondary-button"
                          onClick={() =>
                            toggleAccount(donor)
                          }
                        >
                          {donor.account_status ===
                          'Disabled'
                            ? 'Activate'
                            : 'Disable'}
                        </button>
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>

      {selected && (
        <section className="workspace-panel management-section">
          <div className="management-heading">
            <h2>{selected.full_name}</h2>

            <button
              type="button"
              className="secondary-button"
              onClick={() => setSelected(null)}
            >
              Close
            </button>
          </div>

          <div className="detail-grid">
            <p>
              <strong>Email</strong>
              <br />
              {selected.email}
            </p>

            <p>
              <strong>Phone</strong>
              <br />
              {selected.phone}
            </p>

            <p>
              <strong>Gender</strong>
              <br />
              {selected.gender}
            </p>

            <p>
              <strong>Date of Birth</strong>
              <br />
              {selected.date_of_birth}
            </p>

            <p>
              <strong>Blood Group</strong>
              <br />
              {selected.blood_group}
            </p>

            <p>
              <strong>Genotype</strong>
              <br />
              {selected.genotype}
            </p>

            <p>
              <strong>Address</strong>
              <br />
              {selected.address}
            </p>

            <p>
              <strong>Registered</strong>
              <br />
              {selected.created_at}
            </p>
          </div>
        </section>
      )}
    </AdminRecordsFrame>
  );
}


/* =========================================
   SEEKERS  (view + moderate)
========================================= */

export function AdminSeekers() {
  const [hospitalId, setHospitalId] = useState('');
  const [search, setSearch] = useState('');

  const {
    records,
    setRecords,
    loading,
    message,
    setMessage,
  } = useHospitalRecords(
    hospitalId,
    getHospitalSeekers,
    'seekers'
  );

  const filtered = useMemo(
    () =>
      records.filter((seeker) =>
        matches(search, [
          seeker.full_name,
          seeker.email,
          seeker.phone,
        ])
      ),
    [records, search]
  );

  async function toggleAccount(seeker) {
    const next =
      seeker.account_status === 'Disabled'
        ? 'Active'
        : 'Disabled';

    const confirmed = window.confirm(
      `${next === 'Disabled' ? 'Disable' : 'Activate'} the account for ${seeker.full_name}? This applies to the account everywhere, not just this hospital.`
    );

    if (!confirmed) {
      return;
    }

    try {
      setMessage('');

      await moderateAccount(
        seeker.user_id,
        next
      );

      setRecords((current) =>
        current.map((row) =>
          Number(row.user_id) ===
          Number(seeker.user_id)
            ? { ...row, account_status: next }
            : row
        )
      );
    } catch (error) {
      setMessage(error.message);
    }
  }

  return (
    <AdminRecordsFrame
      title="Seekers"
      description="Seekers who have requested blood at the selected hospital."
      hospitalId={hospitalId}
      onHospitalChange={setHospitalId}
      message={message}
    >
      <section className="workspace-panel">
        <div className="management-heading">
          <div>
            <h2>Requesting Seekers</h2>
            <p>Total: {records.length}</p>
          </div>

          <div className="management-filters">
            <input
              aria-label="Search seekers"
              placeholder="Search seeker"
              value={search}
              onChange={(event) =>
                setSearch(event.target.value)
              }
            />
          </div>
        </div>

        {loading ? (
          <p>Loading seekers...</p>
        ) : filtered.length === 0 ? (
          <p className="workspace-empty">
            No seekers have requested blood
            at this hospital.
          </p>
        ) : (
          <div className="management-table-wrapper">
            <table className="management-table">
              <thead>
                <tr>
                  <th>Name</th>
                  <th>Contact</th>
                  <th>Phone</th>
                  <th>Address</th>
                  <th>Requests</th>
                  <th>Last Request</th>
                  <th>Status</th>
                  <th>Actions</th>
                </tr>
              </thead>

              <tbody>
                {filtered.map((seeker) => (
                  <tr key={seeker.seeker_id}>
                    <td>
                      <strong>
                        {seeker.full_name}
                      </strong>
                    </td>

                    <td>{seeker.email}</td>

                    <td>{seeker.phone}</td>

                    <td>{seeker.address || '-'}</td>

                    <td>{seeker.request_count}</td>

                    <td>
                      {seeker.last_request_at}
                    </td>

                    <td>
                      <span className="status-badge">
                        {seeker.account_status}
                      </span>
                    </td>

                    <td>
                      <button
                        type="button"
                        className="secondary-button"
                        onClick={() =>
                          toggleAccount(seeker)
                        }
                      >
                        {seeker.account_status ===
                        'Disabled'
                          ? 'Activate'
                          : 'Disable'}
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>
    </AdminRecordsFrame>
  );
}


/* =========================================
   APPOINTMENTS
========================================= */

export function AdminAppointments() {
  const [hospitalId, setHospitalId] = useState('');
  const [search, setSearch] = useState('');

  const { records, loading, message } =
    useHospitalRecords(
      hospitalId,
      getHospitalAppointments,
      'appointments'
    );

  const filtered = useMemo(
    () =>
      records.filter((record) =>
        matches(search, [
          record.donor_name,
          record.donor_email,
          record.donor_phone,
          record.blood_group,
          record.status,
        ])
      ),
    [records, search]
  );

  return (
    <AdminRecordsFrame
      title="Appointments"
      description="Donation appointments booked at the selected hospital."
      hospitalId={hospitalId}
      onHospitalChange={setHospitalId}
      message={message}
    >
      <section className="workspace-panel">
        <div className="management-heading">
          <div>
            <h2>Appointments</h2>
            <p>Total: {records.length}</p>
          </div>

          <div className="management-filters">
            <input
              aria-label="Search appointments"
              placeholder="Search appointment"
              value={search}
              onChange={(event) =>
                setSearch(event.target.value)
              }
            />
          </div>
        </div>

        {loading ? (
          <p>Loading appointments...</p>
        ) : filtered.length === 0 ? (
          <p className="workspace-empty">
            No appointments at this hospital.
          </p>
        ) : (
          <div className="management-table-wrapper">
            <table className="management-table">
              <thead>
                <tr>
                  <th>Donor</th>
                  <th>Blood</th>
                  <th>Date</th>
                  <th>Time</th>
                  <th>Contact</th>
                  <th>Phone</th>
                  <th>Status</th>
                </tr>
              </thead>

              <tbody>
                {filtered.map((record) => (
                  <tr key={record.id}>
                    <td>{record.donor_name}</td>
                    <td>{record.blood_group}</td>
                    <td>{record.appointment_date}</td>
                    <td>{record.appointment_time}</td>

                    <td>{record.donor_email}</td>

                    <td>{record.donor_phone}</td>

                    <td>
                      <span className="status-badge">
                        {record.status}
                      </span>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>
    </AdminRecordsFrame>
  );
}


/* =========================================
   DONATIONS
========================================= */

export function AdminDonations() {
  const [hospitalId, setHospitalId] = useState('');
  const [search, setSearch] = useState('');

  const { records, loading, message } =
    useHospitalRecords(
      hospitalId,
      getHospitalDonations,
      'donations'
    );

  const filtered = useMemo(
    () =>
      records.filter((record) =>
        matches(search, [
          record.donation_reference,
          record.donor_name,
          record.blood_group,
          record.unit_code,
        ])
      ),
    [records, search]
  );

  return (
    <AdminRecordsFrame
      title="Donations"
      description="Donations recorded at the selected hospital."
      hospitalId={hospitalId}
      onHospitalChange={setHospitalId}
      message={message}
    >
      <section className="workspace-panel">
        <div className="management-heading">
          <div>
            <h2>Donation Records</h2>
            <p>Total: {records.length}</p>
          </div>

          <div className="management-filters">
            <input
              aria-label="Search donations"
              placeholder="Search donation"
              value={search}
              onChange={(event) =>
                setSearch(event.target.value)
              }
            />
          </div>
        </div>

        {loading ? (
          <p>Loading donations...</p>
        ) : filtered.length === 0 ? (
          <p className="workspace-empty">
            No donations recorded at this hospital.
          </p>
        ) : (
          <div className="management-table-wrapper">
            <table className="management-table">
              <thead>
                <tr>
                  <th>Reference</th>
                  <th>Donor</th>
                  <th>Blood</th>
                  <th>Date</th>
                  <th>Method</th>
                  <th>Unit</th>
                  <th>Status</th>
                </tr>
              </thead>

              <tbody>
                {filtered.map((record) => (
                  <tr key={record.id}>
                    <td>
                      <strong>
                        {record.donation_reference}
                      </strong>
                    </td>

                    <td>{record.donor_name}</td>
                    <td>{record.blood_group}</td>
                    <td>{record.donation_date}</td>
                    <td>{record.entry_method}</td>

                    <td>{record.unit_code || '-'}</td>

                    <td>
                      <span className="status-badge">
                        {record.status}
                      </span>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>
    </AdminRecordsFrame>
  );
}


/* =========================================
   INVENTORY
========================================= */

export function AdminInventory() {
  const [hospitalId, setHospitalId] = useState('');
  const [search, setSearch] = useState('');

  const { records, loading, message } =
    useHospitalRecords(
      hospitalId,
      getInventory,
      'units'
    );

  const filtered = useMemo(
    () =>
      records.filter((unit) =>
        matches(search, [
          unit.unit_code,
          unit.blood_group,
          unit.donor_name,
          unit.status,
        ])
      ),
    [records, search]
  );

  return (
    <AdminRecordsFrame
      title="Blood Inventory"
      description="Blood units held by the selected hospital."
      hospitalId={hospitalId}
      onHospitalChange={setHospitalId}
      message={message}
    >
      <section className="workspace-panel">
        <div className="management-heading">
          <div>
            <h2>Blood Units</h2>
            <p>Total: {records.length}</p>
          </div>

          <div className="management-filters">
            <input
              aria-label="Search blood units"
              placeholder="Search unit"
              value={search}
              onChange={(event) =>
                setSearch(event.target.value)
              }
            />
          </div>
        </div>

        {loading ? (
          <p>Loading inventory...</p>
        ) : filtered.length === 0 ? (
          <p className="workspace-empty">
            No blood units at this hospital.
          </p>
        ) : (
          <div className="management-table-wrapper">
            <table className="management-table">
              <thead>
                <tr>
                  <th>Unit</th>
                  <th>Donor</th>
                  <th>Blood</th>
                  <th>Collected</th>
                  <th>Expires</th>
                  <th>Status</th>
                </tr>
              </thead>

              <tbody>
                {filtered.map((unit) => (
                  <tr key={unit.id}>
                    <td>
                      <strong>
                        {unit.unit_code}
                      </strong>
                    </td>

                    <td>{unit.donor_name}</td>
                    <td>{unit.blood_group}</td>
                    <td>{unit.collection_date}</td>
                    <td>{unit.expiry_date}</td>

                    <td>
                      <span className="status-badge">
                        {unit.status}
                      </span>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>
    </AdminRecordsFrame>
  );
}


/* =========================================
   BLOOD REQUESTS
========================================= */

export function AdminRequests() {
  const [hospitalId, setHospitalId] = useState('');
  const [search, setSearch] = useState('');

  const { records, loading, message } =
    useHospitalRecords(
      hospitalId,
      getHospitalBloodRequests,
      'requests'
    );

  const filtered = useMemo(
    () =>
      records.filter((request) =>
        matches(search, [
          request.tracking_number,
          request.patient_name,
          request.seeker_name,
          request.blood_group,
          request.status,
        ])
      ),
    [records, search]
  );

  return (
    <AdminRecordsFrame
      title="Blood Requests"
      description="Blood requests received by the selected hospital."
      hospitalId={hospitalId}
      onHospitalChange={setHospitalId}
      message={message}
    >
      <section className="workspace-panel">
        <div className="management-heading">
          <div>
            <h2>Requests</h2>
            <p>Total: {records.length}</p>
          </div>

          <div className="management-filters">
            <input
              aria-label="Search blood requests"
              placeholder="Search request"
              value={search}
              onChange={(event) =>
                setSearch(event.target.value)
              }
            />
          </div>
        </div>

        {loading ? (
          <p>Loading requests...</p>
        ) : filtered.length === 0 ? (
          <p className="workspace-empty">
            No blood requests at this hospital.
          </p>
        ) : (
          <div className="management-table-wrapper">
            <table className="management-table">
              <thead>
                <tr>
                  <th>Tracking</th>
                  <th>Patient</th>
                  <th>Blood</th>
                  <th>Units</th>
                  <th>Urgency</th>
                  <th>Seeker</th>
                  <th>Phone</th>
                  <th>Status</th>
                </tr>
              </thead>

              <tbody>
                {filtered.map((request) => (
                  <tr key={request.id}>
                    <td>
                      <strong>
                        {request.tracking_number}
                      </strong>
                    </td>

                    <td>{request.patient_name}</td>
                    <td>{request.blood_group}</td>
                    <td>{request.quantity}</td>
                    <td>{request.urgency}</td>

                    <td>{request.seeker_name}</td>

                    <td>{request.seeker_phone}</td>

                    <td>
                      <span className="status-badge">
                        {request.status}
                      </span>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>
    </AdminRecordsFrame>
  );
}
