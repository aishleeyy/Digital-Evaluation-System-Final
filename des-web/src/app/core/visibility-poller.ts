/** One request cycle at a time, staggered across devices and paused in background tabs. */
export function startVisibilityPoller(task: () => Promise<void>, intervalMs = 20000): () => void {
  let stopped = false;
  let running = false;
  let timer: ReturnType<typeof setTimeout> | undefined;
  const schedule = (delay = intervalMs + Math.random() * intervalMs * 0.25) => {
    if (stopped || document.hidden) return;
    clearTimeout(timer);
    timer = setTimeout(() => { void tick(); }, delay);
  };
  const tick = async () => {
    if (stopped || document.hidden || running) return;
    running = true;
    try { await task(); }
    catch (error) { console.error('Status refresh failed:', error); }
    finally { running = false; schedule(); }
  };
  const visibilityChanged = () => {
    clearTimeout(timer);
    if (!running) schedule(Math.random() * 1000);
  };
  document.addEventListener('visibilitychange', visibilityChanged);
  schedule();
  return () => {
    stopped = true;
    clearTimeout(timer);
    document.removeEventListener('visibilitychange', visibilityChanged);
  };
}
