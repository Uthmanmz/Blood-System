import {
  API_BASE_URL,
  apiGet,
  apiPost,
} from './api';


export function getOrganisationAnalytics() {
  return apiGet(
    '/organisation/analytics.php'
  );
}


export function getOrganisationHospitals() {
  return apiGet(
    '/hospitals/list.php'
  );
}


export function createOrganisationNotice(data) {
  return apiPost(
    '/organisation/create-notice.php',
    data
  );
}
export function createOrganisationHospital(data) {
  return apiPost(
    '/hospitals/create.php',
    data
  );
}


export function changeOrganisationHospitalStatus(
  hospitalId,
  status,
  reason = ''
) {
  return apiPost(
    '/hospitals/status.php',
    {
      hospital_id: hospitalId,
      status,
      reason,
    }
  );
}


export function getHospitalCertificateUrl(
  hospitalId
) {
  return (
    `${API_BASE_URL}/hospitals/certificate.php` +
    `?hospital_id=${encodeURIComponent(
      hospitalId
    )}`
  );
}


export function getHospitalAdmins() {
  return apiGet(
    '/hospital-admins/list.php'
  );
}


export function createHospitalAdmin(data) {
  return apiPost(
    '/hospital-admins/create.php',
    data
  );
}


/* =========================================
   SUPERADMIN OVERSIGHT
========================================= */

export function getAllPersonnel() {
  return apiGet(
    '/personnel/list.php'
  );
}


export function getHospitalSeekers(hospitalId) {
  return apiGet(
    `/seekers/hospital-list.php?hospital_id=${encodeURIComponent(
      hospitalId
    )}`
  );
}


export function moderateAccount(userId, status) {
  return apiPost(
    '/organisation/moderate-account.php',
    {
      user_id: userId,
      status,
    }
  );
}