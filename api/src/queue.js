const POLL_MS = 1_000;
const SHUTDOWN_GRACE_MS = 60_000;

/**
 * SQLite-backed worker. It polls for the next eligible scan (priority, then
 * FIFO, one scan per host at a time), runs at most `maxConcurrentScans` in
 * parallel, retries failures with backoff and reports every outcome to the outbox.
 */
export function createQueue({ store, outbox, run, stepIds, config, log }) {
  const inFlight = new Set();
  const controllers = new Map(); // scan id → AbortController of the run in progress
  let timer = null;
  let stopping = false;

  async function execute(scan) {
    // Every step is listed as pending up front so the progress page can show them all.
    const steps = Object.fromEntries(stepIds.map(id => [id, 'pending']));
    const onStep = (id, state) => {
      steps[id] = state;
      store.setSteps(scan.id, steps);
    };
    store.setSteps(scan.id, steps);
    const started = Date.now();
    const controller = new AbortController();
    controllers.set(scan.id, controller);
    try {
      const report = await run(scan, { config, onStep, signal: controller.signal });
      if (!(await store.complete(scan.id, report))) return; // canceled or deleted while it ran
      outbox.enqueue('scan.finished', store.getById(scan.id));
      log.info('scan terminé', { scanId: scan.id, host: scan.host, ms: Date.now() - started, quality: report.scores.quality });
      const purge = await store.enforceQuota();
      if (purge.purged) log.warn('quota atteint : purge des plus anciens scans', purge);
    } catch (err) {
      const { willRetry, ignored } = store.fail(scan.id, err.message || String(err));
      if (ignored) return;
      log.warn('scan en échec', { scanId: scan.id, host: scan.host, willRetry, error: err.message });
      if (!willRetry) outbox.enqueue('scan.failed', store.getById(scan.id));
    } finally {
      controllers.delete(scan.id);
    }
  }

  function tick() {
    if (stopping) return;
    // claimNext enforces the concurrency cap itself, so looping is safe.
    for (let scan = store.claimNext(config.maxConcurrentScans); scan; scan = store.claimNext(config.maxConcurrentScans)) {
      const job = execute(scan).catch(err => log.error('worker', { scanId: scan.id, error: err.message }))
        .finally(() => { inFlight.delete(job); setImmediate(tick); });
      inFlight.add(job);
    }
  }

  return {
    start() {
      const recovered = store.recoverInterrupted();
      if (recovered) log.warn('scans interrompus remis en file', { count: recovered });
      timer = setInterval(tick, POLL_MS);
      timer.unref();
      tick();
    },
    /** Wakes the worker right after a scan is created, instead of waiting for the next poll. */
    poke: () => setImmediate(tick),
    /** Tells the run of a scan to stop (the caller has already marked the scan as canceled or deleted). */
    abort: id => controllers.get(id)?.abort(),
    /** Stops claiming new scans and waits (bounded) for the running ones. */
    async stop() {
      stopping = true;
      clearInterval(timer);
      await Promise.race([
        Promise.allSettled([...inFlight]),
        new Promise(resolve => setTimeout(resolve, SHUTDOWN_GRACE_MS).unref()),
      ]);
    },
  };
}
