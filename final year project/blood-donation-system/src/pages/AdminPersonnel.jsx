import { useEffect, useMemo, useState } from 'react';

import AdminSidebar from '../components/AdminSidebar';
import HospitalSelector from '../components/HospitalSelector';

import {
  getAllPersonnel,
} from '../services/organisationApi';

import {
  createHospitalPersonnel,
  updatePersonnelStatus,
} from '../services/hospitalAdminApi';

import {
  PERSONNEL_PERMISSIONS,
} from '../services/personnelApi';

import '../styles/adminDashboard.css';
import '../styles/newPages.css';


const PERMISSION_OPTIONS = Object.entries(
  PERSONNEL_PERMISSIONS
);


function AdminPersonnel() {
  const [personnel, setPersonnel] = useState([]);
  const [search, setSearch] = useState('');
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [message, setMessage] = useState('');
  const [showForm, setShowForm] = useState(false);

  const [hospitalId, setHospitalId] = useState('');
  const [permissions, setPermissions] = useState([]);


  useEffect(() => {
    let active = true;

    async function load() {
      try {
        setLoading(true);

        const response = await getAllPersonnel();

        if (active) {
          setPersonnel(
            response.data.personnel || []
          );

          setMessage('');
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
  }, []);


  const filtered = useMemo(() => {
    const query = search.trim().toLowerCase();

    if (!query) {
      return personnel;
    }

    return personnel.filter((person) =>
      [
        person.full_name,
        person.email,
        person.phone,
        person.job_title,
        person.staff_number,
        person.hospital_name,
      ]
        .join(' ')
        .toLowerCase()
        .includes(query)
    );
  }, [personnel, search]);


  function togglePermission(permission) {
    setPermissions((current) =>
      current.includes(permission)
        ? current.filter(
            (item) => item !== permission
          )
        : [...current, permission]
    );
  }


  async function handleSubmit(event) {
    event.preventDefault();

    if (saving) {
      return;
    }

    if (!hospitalId) {
      setMessage(
        'Select the hospital this staff member belongs to.'
      );

      return;
    }

    const form = event.currentTarget;
    const values = new FormData(form);

    try {
      setSaving(true);
      setMessage('');

      await createHospitalPersonnel({
        hospital_id: Number(hospitalId),

        full_name:
          values.get('full_name').trim(),

        email: values.get('email').trim(),
        phone: values.get('phone').trim(),
        password: values.get('password'),

        staff_number:
          values.get('staff_number').trim(),

        job_title:
          values.get('job_title').trim(),

        permissions,
      });

      form.reset();
      setPermissions([]);
      setHospitalId('');
      setShowForm(false);

      setMessage(
        'Personnel account created successfully.'
      );

      const response = await getAllPersonnel();

      setPersonnel(response.data.personnel || []);
    } catch (error) {
      setMessage(error.message);
    } finally {
      setSaving(false);
    }
  }


  async function toggleStatus(person) {
    const next =
      person.account_status === 'Disabled'
        ? 'Active'
        : 'Disabled';

    const confirmed = window.confirm(
      `${next === 'Disabled' ? 'Disable' : 'Activate'} the account for ${person.full_name}?`
    );

    if (!confirmed) {
      return;
    }

    try {
      setMessage('');

      await updatePersonnelStatus(
        person.id,
        next
      );

      setPersonnel((current) =>
        current.map((row) =>
          Number(row.id) === Number(person.id)
            ? { ...row, account_status: next }
            : row
        )
      );
    } catch (error) {
      setMessage(error.message);
    }
  }


  return (
    <main className="admin-layout">
      <AdminSidebar />

      <section className="admin-main">
        <h1>Personnel</h1>

        <p>
          Blood bank staff across every hospital.
        </p>

        {message && (
          <p className="workspace-notice">{message}</p>
        )}

        <div className="management-filters">
          <input
            aria-label="Search personnel"
            placeholder="Search name, email or hospital"
            value={search}
            onChange={(event) =>
              setSearch(event.target.value)
            }
          />

          <button
            type="button"
            className="secondary-button"
            onClick={() =>
              setShowForm((value) => !value)
            }
          >
            {showForm
              ? 'Cancel'
              : 'Add Personnel'}
          </button>
        </div>


        {showForm && (
          <section className="workspace-panel">
            <div className="management-heading">
              <h2>New Personnel Account</h2>
            </div>

            <form onSubmit={handleSubmit}>
              <div className="management-form">
                <label>
                  Full Name *
                  <input
                    name="full_name"
                    required
                  />
                </label>

                <label>
                  Email *
                  <input
                    name="email"
                    type="email"
                    required
                  />
                </label>

                <label>
                  Phone *
                  <input
                    name="phone"
                    required
                  />
                </label>

                <label>
                  Password *
                  <input
                    name="password"
                    type="password"
                    minLength={8}
                    required
                  />
                </label>

                <label>
                  Staff ID *
                  <input
                    name="staff_number"
                    required
                  />
                </label>

                <label>
                  Job Title *
                  <input
                    name="job_title"
                    required
                  />
                </label>
              </div>

              <div className="management-filters">
                <label>
                  Hospital *
                  <HospitalSelector
                    value={hospitalId}
                    onChange={setHospitalId}
                    ariaLabel="Hospital for new personnel"
                  />
                </label>
              </div>

              <fieldset className="management-form">
                <legend>Permissions</legend>

                {PERMISSION_OPTIONS.map(
                  ([key, permission]) => (
                    <label key={key}>
                      <input
                        type="checkbox"
                        checked={permissions.includes(
                          permission
                        )}
                        onChange={() =>
                          togglePermission(permission)
                        }
                      />

                      {permission}
                    </label>
                  )
                )}
              </fieldset>

              <button
                type="submit"
                className="application-button"
                disabled={saving}
              >
                {saving
                  ? 'Creating...'
                  : 'Create Personnel'}
              </button>
            </form>
          </section>
        )}


        <section className="workspace-panel">
          {loading ? (
            <p className="workspace-empty">
              Loading personnel...
            </p>
          ) : filtered.length === 0 ? (
            <p className="workspace-empty">
              No matching personnel found.
            </p>
          ) : (
            <div className="management-table-wrapper">
              <table className="management-table">
                <thead>
                  <tr>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Job Title</th>
                    <th>Staff No.</th>
                    <th>Hospital</th>
                    <th>Status</th>
                    <th>Actions</th>
                  </tr>
                </thead>

                <tbody>
                  {filtered.map((person) => (
                    <tr key={person.id}>
                      <td>
                        <strong>
                          {person.full_name}
                        </strong>
                      </td>

                      <td>{person.email}</td>

                      <td>{person.job_title}</td>

                      <td>
                        {person.staff_number || '-'}
                      </td>

                      <td>{person.hospital_name}</td>

                      <td>
                        <span className="status-badge">
                          {person.account_status}
                        </span>
                      </td>

                      <td>
                        <button
                          type="button"
                          className="secondary-button"
                          onClick={() =>
                            toggleStatus(person)
                          }
                        >
                          {person.account_status ===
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
      </section>
    </main>
  );
}


export default AdminPersonnel;
