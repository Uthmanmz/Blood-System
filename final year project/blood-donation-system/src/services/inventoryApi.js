import { apiGet, apiPost } from './api';

export function getInventory(hospitalId) {
  const query = hospitalId
    ? `?hospital_id=${encodeURIComponent(
        hospitalId
      )}`
    : '';

  return apiGet(`/inventory/list.php${query}`);
}

export function getInventorySummary(hospitalId) {
  const query = hospitalId
    ? `?hospital_id=${encodeURIComponent(
        hospitalId
      )}`
    : '';

  return apiGet(`/inventory/summary.php${query}`);
}

export function releaseBloodUnit(bloodUnitId) {
  return apiPost('/inventory/release.php', {
    blood_unit_id: bloodUnitId,
  });
}

export function discardBloodUnit(
  bloodUnitId,
  reason
) {
  return apiPost('/inventory/discard.php', {
    blood_unit_id: bloodUnitId,
    reason,
  });
}

export function setBloodUnitStatus(
  bloodUnitId,
  status
) {
  return apiPost('/inventory/set-status.php', {
    blood_unit_id: bloodUnitId,
    status,
  });
}