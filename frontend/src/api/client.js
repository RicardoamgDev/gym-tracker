import axiosInstance from '../helpers/axiosInstance'

export const Auth = {
  register: (data) => axiosInstance.post('/register', data).then(r => r.data),
  login: (data) => axiosInstance.post('/login', data).then(r => r.data),
  me: () => axiosInstance.get('/me').then(r => r.data),
  logout: () => axiosInstance.post('/logout'),
}

export const MuscleGroups = {
  list: () => axiosInstance.get('/muscle-groups').then(r => r.data),
  create: (data) => axiosInstance.post('/muscle-groups', data).then(r => r.data),
}

export const Exercises = {
  list: () => axiosInstance.get('/exercises').then(r => r.data),
  create: (data) => axiosInstance.post('/exercises', data).then(r => r.data),
  remove: (id) => axiosInstance.delete(`/exercises/${id}`),
  // { sessions, best_weight, best_e1rm }; exclude omite la sesión que se edita
  history: (id, params) => axiosInstance.get(`/exercises/${id}/history`, { params }).then(r => r.data),
}

export const Workouts = {
  // Paginado: { data, current_page, last_page, total }. params: from, before, page, per_page
  list: (params) => axiosInstance.get('/workouts', { params }).then(r => r.data),
  get: (id) => axiosInstance.get(`/workouts/${id}`).then(r => r.data),
  create: (data) => axiosInstance.post('/workouts', data).then(r => r.data),
  update: (id, data) => axiosInstance.put(`/workouts/${id}`, data).then(r => r.data),
  remove: (id) => axiosInstance.delete(`/workouts/${id}`),
}

export const Stats = {
  progression: (exerciseId) =>
    axiosInstance.get('/stats/progression', { params: { exercise_id: exerciseId } }).then(r => r.data),
  weeklyVolume: () => axiosInstance.get('/stats/weekly-volume').then(r => r.data),
  muscleDistribution: () => axiosInstance.get('/stats/muscle-distribution').then(r => r.data),
  calendar: () => axiosInstance.get('/stats/calendar').then(r => r.data),
}

export const ProgramTemplates = {
  list: () => axiosInstance.get('/program-templates').then(r => r.data),
  get: (id) => axiosInstance.get(`/program-templates/${id}`).then(r => r.data),
}

// Periodización opcional. current() devuelve null si no hay plan activo o en pausa.
export const Program = {
  current: () => axiosInstance.get('/program').then(r => r.data.program),
  activate: (data) => axiosInstance.post('/program', data).then(r => r.data.program),
  pause: () => axiosInstance.post('/program/pause').then(r => r.data.program),
  resume: () => axiosInstance.post('/program/resume').then(r => r.data.program),
  skipBlock: () => axiosInstance.post('/program/skip-block').then(r => r.data.program),
  move: (data) => axiosInstance.post('/program/move', data).then(r => r.data.program),
  restart: () => axiosInstance.post('/program/restart').then(r => r.data.program),
  deactivate: () => axiosInstance.delete('/program'),
  // { status: off | not_started | paused | finished | transition | rest | session, ... }
  today: (date) => axiosInstance.get('/program/today', { params: date ? { date } : {} }).then(r => r.data),
  week: (n) => axiosInstance.get(`/program/weeks/${n}`).then(r => r.data),
}

export const ExerciseMaxes = {
  list: (params) => axiosInstance.get('/exercise-maxes', { params }).then(r => r.data),
  create: (data) => axiosInstance.post('/exercise-maxes', data).then(r => r.data),
}

export default axiosInstance
