const reports = "proliv.lostRequests",
  pause = (ms) => new Promise((done) => setTimeout(done, ms));

// The browser also breaks requests when the visitor leaves the page. This is not an error.
let leaving = false,
  reporting = false;
addEventListener("pagehide", () => (leaving = true));
addEventListener("pageshow", () => (leaving = false));

// Browsers can forbid the storage. Then the reports live until the page is reloaded.
let memory = [];
function load() {
  try {
    return JSON.parse(localStorage.getItem(reports)) || [];
  } catch {
    return memory;
  }
}
function save(list) {
  memory = list.slice(-10);
  try {
    localStorage.setItem(reports, JSON.stringify(memory));
  } catch {}
}

function remember(method, url, fields) {
  if (leaving) return;
  const { pathname: path } = new URL(url, location.href);
  save([...load(), { method, path, at: Date.now(), online: navigator.onLine, ...fields }]);
}

/** Sends the saved reports to the error log. A report that cannot be delivered waits for the next time. */
async function report() {
  if (reporting) return;
  reporting = true;
  try {
    for (let [x] = load(); x; [x] = load()) {
      const { at, ...fields } = x,
        secondsAgo = Math.min(Math.max(Math.round((Date.now() - at) / 1000), 0), 604800);
      const { status } = await fetch("/api/v1/client-errors", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ ...fields, secondsAgo }),
      });
      if (status === 429 || status >= 500) return;
      save(load().slice(1));
    }
  } catch {
  } finally {
    reporting = false;
  }
}

/**
 * Sends a request and reads the JSON answer. After a lost connection it repeats only the requests
 * that are safe to repeat: reading, and writing with an Idempotency-Key.
 */
export async function send(url, options = {}) {
  const { method = "GET", headers = {} } = options,
    repeatable = method === "GET" || "Idempotency-Key" in headers;
  let response, x;
  try {
    response = await fetch(url, options);
  } catch {
    if (repeatable) {
      await pause(1000);
      response = await fetch(url, options).catch(() => null);
    }
    remember(method, url, { recovered: !!response });
    if (!response) throw Error("Нет связи с сервером. Проверьте интернет и попробуйте ещё раз.");
  }
  if (response.status === 204) x = null;
  else
    try {
      x = await response.json();
    } catch {
      remember(method, url, { status: response.status });
      throw Error("Сервер временно не отвечает. Попробуйте ещё раз через минуту.");
    }
  report();
  return { response, x };
}
