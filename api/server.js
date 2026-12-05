import { loadConfig } from './src/config.js';
import { log, setLogLevel } from './src/logger.js';
import { openDatabase } from './src/db.js';
import { createClientStore } from './src/clients.js';
import { createScanStore } from './src/scans.js';
import { createScheduleStore, createScheduler } from './src/schedules.js';
import { createOutbox } from './src/outbox.js';
import { createQueue } from './src/queue.js';
import { runPipeline, STEP_IDS } from './src/pipeline.js';
import { createApp } from './src/app.js';
import { createPdfRenderer } from './src/pdf.js';

let config;
try {
  config = loadConfig();
} catch (err) {
  process.stderr.write(`Configuration invalide : ${err.message}\n`);
  process.exit(1);
}
setLogLevel(config.logLevel);

const db = openDatabase(config.dbFile);
const clients = createClientStore({ db });
const store = createScanStore({ db, dataDir: config.dataDir, maxStorageBytes: config.maxStorageBytes, dbFile: config.dbFile, maxScansPerDay: config.maxScansPerDay });
const outbox = createOutbox({ db, clients, log });
const geminiModels = [config.geminiModel, config.geminiFallbackModel].filter((m, i, all) => m && all.indexOf(m) === i);
const queue = createQueue({ store, outbox, run: (scan, options) => runPipeline(scan, { ...options, geminiModels }), stepIds: STEP_IDS, config, log });
const schedules = createScheduleStore({ db });
const scheduler = createScheduler({ schedules, store, queue, log });
const renderPdf = createPdfRenderer({ browserPath: config.browserPath, timeoutMs: config.toolTimeoutMs });
const app = createApp({ store, schedules, scheduler, clients, queue, outbox, renderPdf, log });

if (!clients.list().some(c => c.role === 'admin' && !c.revokedAt)) {
  log.warn('aucun client admin : en créer un avec « node bin/clients.js create --name <nom> --role admin »');
}

const server = app.listen(config.port, () => {
  log.info('moteur démarré', { port: config.port, version: config.version, concurrency: config.maxConcurrentScans });
  outbox.start();
  queue.start();
  scheduler.start();
  // Also covers a cap that was lowered since the last run.
  store.enforceQuota().then(purge => purge.purged && log.warn('quota dépassé au démarrage : purge', purge));
});

let shuttingDown = false;
async function shutdown(signal) {
  if (shuttingDown) return;
  shuttingDown = true;
  log.info('arrêt demandé', { signal });
  server.close();
  scheduler.stop();
  outbox.stop();
  await queue.stop(); // lets the running scan finish (bounded)
  db.close();
  process.exit(0);
}
process.on('SIGTERM', () => shutdown('SIGTERM'));
process.on('SIGINT', () => shutdown('SIGINT'));
process.on('unhandledRejection', err => log.error('promesse rejetée non gérée', { error: String(err?.message ?? err) }));
