import {
  apiGet,
  apiPost,
} from './api';


export function loginUser(email, password) {
  return apiPost('/auth/login.php', {
    email,
    password,
  });
}


export function getCurrentUser() {
  return apiGet('/auth/me.php');
}


export function logoutUser() {
  return apiPost('/auth/logout.php');
}


export function setPassword(data) {
  return apiPost('/auth/set-password.php', data);
}