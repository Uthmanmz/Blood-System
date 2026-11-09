import { apiGet, apiPost } from './api';

export function getHospitalDonations(
  hospitalId
) {
  const query = hospitalId
    ? `?hospital_id=${encodeURIComponent(
        hospitalId
      )}`
    : '';

  return apiGet(
    `/donations/hospital-list.php${query}`
  );
}

export function recordDonationFromAppointment(
  appointmentId,
  notes = ''
) {
  return apiPost(
    '/donations/record-from-appointment.php',
    {
      appointment_id: appointmentId,
      notes,
    }
  );
}

export function recordManualDonation(
  donorId,
  notes = ''
) {
  return apiPost(
    '/donations/record-manual.php',
    {
      donor_id: donorId,
      notes,
    }
  );
}