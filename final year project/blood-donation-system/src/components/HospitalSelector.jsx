import { useEffect, useState } from 'react';

import {
  getOrganisationHospitals,
} from '../services/organisationApi';


function HospitalSelector({
  value,
  onChange,
  ariaLabel = 'Select hospital',
}) {
  const [hospitals, setHospitals] = useState([]);

  useEffect(() => {
    let active = true;

    getOrganisationHospitals()
      .then((response) => {
        if (active) {
          setHospitals(
            response.data.hospitals || []
          );
        }
      })
      .catch(() => {
        if (active) {
          setHospitals([]);
        }
      });

    return () => {
      active = false;
    };
  }, []);

  return (
    <select
      aria-label={ariaLabel}
      value={value}
      onChange={(event) =>
        onChange(event.target.value)
      }
    >
      <option value="">Select a hospital</option>

      {hospitals.map((hospital) => (
        <option
          key={hospital.id}
          value={hospital.id}
        >
          {hospital.name} ({hospital.status})
        </option>
      ))}
    </select>
  );
}


export default HospitalSelector;
