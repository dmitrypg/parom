import { initial, setNetwork } from "../lib/trips.js";

// REST API /api/v1/admin. The server keeps the session in a cookie that scripts cannot read.
async function request(method, path, body, key) {
  const response = await fetch("/api/v1" + path, {
      method,
      headers: {
        ...(body && { "Content-Type": "application/json" }),
        ...(key && { "Idempotency-Key": key }),
      },
      body: body && JSON.stringify(body),
    }),
    x = response.status === 204 ? null : await response.json();
  if (response.ok) return x;
  if (response.status === 401)
    throw Object.assign(Error("Сеанс завершён. Войдите снова."), { signedOut: true });
  throw Error([x.error, ...Object.values(x.violations || {})].filter(Boolean).join(". "));
}

const ticket = (p) => "/admin/tickets/" + encodeURIComponent(p.id);

// Method, address and body of each action of the panel.
const actions = {
  password: (p) => [
    "POST",
    "/admin/auth/password",
    { email: p.email, password: p.password, captcha: p.captcha },
  ],
  verify: (p) => ["POST", "/admin/auth/code", { email: p.email, code: p.code.trim() }],
  logout: () => ["DELETE", "/admin/auth/session"],
  issue: ({ key, n, email, consent, source, hold }) => [
    "POST",
    "/admin/tickets",
    { key, n, email, consent, source, hold },
  ],
  cancel: (p) => ["DELETE", ticket(p)],
  rebook: (p) => ["POST", ticket(p) + "/move", { key: p.key }],
  offer: (p) => ["POST", ticket(p) + "/offer", { key: p.key }],
  resend: (p) => ["POST", ticket(p) + "/resend"],
  absence: (p) => ["POST", ticket(p) + "/absence", { used: p.used }],
  unboard: (p) => ["DELETE", ticket(p) + "/boarding"],
  check: (p) => ["POST", "/admin/boarding/check", { token: p.token }],
  board: (p) => ["POST", "/admin/boarding", { token: p.token, n: p.n, used: p.used }],
  reserve: ({ key, n, until, reason }) => ["POST", "/admin/holds", { key, n, until, reason }],
  approve: (p) => ["POST", "/admin/holds/" + p.id + "/decision", { yes: p.yes }],
  releaseHold: (p) => ["DELETE", "/admin/holds/" + p.id],
  create: (p) => ["POST", "/admin/departures", { items: p.items, publish: p.publish }],
  preview: (p) => ["POST", "/admin/departures/preview", { items: p.items }],
  batch: (p) => ["PATCH", "/admin/departures", { keys: p.keys, patch: p.patch }],
  delay: (p) => ["POST", "/admin/departures/move", { key: p.key, target: p.target }],
  vehicle: (p) => ["PUT", "/admin/vehicles", { vehicle: p.vehicle }],
  template: (p) => ["POST", "/admin/schedule-templates", { name: p.name, values: p.values }],
  limits: ({ day, dir, limits, max, user, trip, open, close, quota, release }) => [
    "PUT",
    "/admin/limits",
    { day, dir, limits, max, user, trip, open, close, quota, release },
  ],
  rule: ({ id, d, end, r, v, allR, allV, limit }) =>
    id
      ? ["DELETE", "/admin/limit-rules/" + id]
      : ["POST", "/admin/limit-rules", { d, end, r, v, allR, allV, limit }],
  staff: (p) => ["PUT", "/admin/users", { member: p.member }],
  messages: (p) => ["PUT", "/admin/mail-subjects", { messages: p.messages }],
  content: ({ r, v, point }) => ["PUT", "/admin/boarding-points", { r, v, point }],
  site: ({ section, rows, title, description, intro, signature }) => [
    "PUT",
    "/admin/content/" + section,
    { rows, title, description, intro, signature },
  ],
  doc: (p) => ["PUT", "/admin/documents/" + p.index, { name: p.name, url: p.url }],
  settings: (p) => ["PUT", "/admin/ticket-settings", { title: p.title, sources: p.sources }],
  export: (p) => ["POST", "/admin/exports", { report: p.report }],
};

// The login page needs only these fields.
async function guest() {
  const x = await request("GET", "/site");
  return {
    ...initial(),
    preview: x.demo,
    delivery: x.mailEnabled,
    title: x.ticketTitle,
    rows: [],
    email: "",
    role: "",
  };
}

async function load(p) {
  const query = { d: p.d, end: p.end, r: p.r, v: p.v };
  for (const flag of ["allR", "allV", "desk"]) if (p[flag]) query[flag] = 1;
  try {
    const x = await request(
      "GET",
      "/admin/panel?" + new URLSearchParams(Object.entries(query).filter(([, y]) => y != null)),
    );
    setNetwork(x.directions, x.transports);
    return x;
  } catch (e) {
    if (e.signedOut) return guest();
    throw e;
  }
}

let last;

/** Runs one action and returns its answer together with the fresh state of the panel. */
export default async function adminApi(a, p) {
  if (a === "challenge") {
    const x = await request("POST", "/admin/auth/captcha");
    return { challenge: { id: x.id, src: x.image, key: x.clientKey } };
  }
  if (a === "read") return (last = await load(p));
  const [method, path, body] = actions[a](p),
    result = await request(method, path, body, p.req ?? p.request);
  try {
    return { ...(last = await load(p)), ...result };
  } catch (e) {
    // The operation is done, so a failed refresh must not look like a failed operation.
    if (!last) throw e;
    return { ...last, ...result };
  }
}
