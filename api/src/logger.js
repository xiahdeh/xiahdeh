const LEVELS = { error: 0, warn: 1, info: 2, debug: 3 };

let threshold = LEVELS.info;

export function setLogLevel(level) {
  threshold = LEVELS[level] ?? LEVELS.info;
}

// One JSON object per line on stdout/stderr: Docker collects and rotates it,
// so nothing is written to the data volume.
function emit(level, msg, fields) {
  if (LEVELS[level] > threshold) return;
  const line = JSON.stringify({ t: new Date().toISOString(), level, msg, ...fields });
  (level === 'error' || level === 'warn' ? process.stderr : process.stdout).write(line + '\n');
}

export const log = {
  error: (msg, fields) => emit('error', msg, fields),
  warn:  (msg, fields) => emit('warn', msg, fields),
  info:  (msg, fields) => emit('info', msg, fields),
  debug: (msg, fields) => emit('debug', msg, fields),
};
