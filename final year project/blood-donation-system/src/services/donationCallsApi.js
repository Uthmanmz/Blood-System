import {
  apiGet,
  apiPost,
} from './api';


export function getPublicCalls({
  blood_group = '',
  city = '',
  limit = 50,
} = {}) {
  const query = new URLSearchParams();

  if (blood_group) {
    query.set('blood_group', blood_group);
  }

  if (city) {
    query.set('city', city);
  }

  if (limit) {
    query.set('limit', String(limit));
  }

  const suffix = query.toString();

  return apiGet(
    `/donation-calls/public-list.php${suffix ? `?${suffix}` : ''}`
  );
}


export function getDonationCall(callId) {
  return apiGet(
    `/donation-calls/detail.php?id=${callId}`
  );
}


export function getDonorCalls() {
  return apiGet(
    '/donation-calls/donor-list.php'
  );
}


export function getMyEligibility() {
  return apiGet(
    '/donors/eligibility.php'
  );
}


export function getHospitalDonationCalls() {
  return apiGet(
    '/donation-calls/list.php'
  );
}


export function createDonationCall(data) {
  return apiPost(
    '/donation-calls/create.php',
    data
  );
}


export function closeDonationCall(
  callId,
  status
) {
  return apiPost(
    '/donation-calls/close.php',
    {
      call_id: callId,
      status,
    }
  );
}
