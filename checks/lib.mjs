import { execFileSync } from "node:child_process";
import { randomUUID } from "node:crypto";
const e = process.env;
if (!e.CHECK_URL) throw Error("Запускайте через npm run check");
export const id = randomUUID,
    W = e.CHECK_URL,
    PW = e.CHECK_PASSWORD,
    G = e.CHECK_GROUP;
/** One request to the temporary database. */
export const sql = (input) =>
    execFileSync(
        e.CHECK_PSQL,
        ["-h", "127.0.0.1", "-p", e.CHECK_PG, "-U", "check", "-d", "check", "-qAt", "-v", "ON_ERROR_STOP=1"],
        { input },
    )
        .toString()
        .trim();
// Requests are limited per address, so each scenario takes a new one.
let count = 0,
    ip = "";
export const newIp = () => (ip = `10.${G}.${++count}.7`);
newIp();
export async function rq(method, path, body, token, key, headers = {}) {
    const r = await fetch(W + (path.startsWith("/admin") ? path : "/api/v1" + path), {
        method,
        headers: {
            "X-Forwarded-For": ip,
            ...(body != null && { "Content-Type": "application/json" }),
            ...(token && { Authorization: "Bearer " + token }),
            ...(key && { "Idempotency-Key": key }),
            ...headers,
        },
        body: body == null ? undefined : typeof body === "string" ? body : JSON.stringify(body),
    });
    const text = await r.text();
    let b = null;
    try {
        b = text ? JSON.parse(text) : null;
    } catch {
        b = { RAW: text.slice(0, 200) };
    }
    return { s: r.status, b, h: r.headers };
}
export const answer = (challenge) => sql(`select answer from captcha_challenge where id='${challenge}'`);
export async function cap(purpose) {
    const x = await rq("POST", "/captcha", { purpose });
    return { id: x.b.id, answer: answer(x.b.id) };
}
let site;
export async function consent() {
    site ??= (await rq("GET", "/site")).b;
    return {
        terms: true,
        policy: true,
        termsVersion: site.documents[0].version,
        policyVersion: site.documents[1].version,
    };
}
/** Token of a passenger. */
export async function client(email) {
    newIp();
    const c = await rq("POST", "/auth/code", { email, captcha: await cap("code"), consent: await consent() });
    if (!c.b?.code) throw Error("Код пассажира: " + JSON.stringify(c.b));
    return (await rq("POST", "/auth/code/login", { email, code: c.b.code })).b.token;
}
/** Token of an employee. An administrator also enters the code. */
export async function staff(email) {
    newIp();
    const x = await rq("POST", "/auth/password/login", { email, password: PW, captcha: await cap("password") });
    if (x.s === 202) return (await rq("POST", "/auth/code/login", { email, code: x.b.code, portal: "staff" })).b.token;
    if (!x.b?.token) throw Error("Вход сотрудника: " + JSON.stringify(x.b));
    return x.b.token;
}
/** Session of the administrator panel: call(action, data). */
export async function admin(email) {
    newIp();
    let cookie = "";
    const call = async (a, data = {}) => {
        const r = await rq(
            "POST",
            "/admin/trip-api",
            { d: day(1), r: 0, v: 0, allR: true, allV: true, desk: true, a, ...data },
            null,
            null,
            cookie ? { Cookie: cookie } : {},
        );
        const set = r.h.getSetCookie()[0];
        if (set) cookie = set.split(";")[0];
        return r;
    };
    const c = (await call("challenge", { purpose: "password", desk: false })).b.challenge;
    const x = await call("password", { email, password: PW, captcha: { id: c.id, answer: answer(c.id) }, desk: false });
    if (x.b?.code) await call("verify", { email, code: x.b.code, desk: false });
    if (!cookie) throw Error("Вход администратора: " + JSON.stringify(x.b));
    return call;
}
/** Moscow date, n days from today. */
export const day = (n) => new Date(Date.now() + 10800000 + n * 864e5).toISOString().slice(0, 10);
/** Boarding is open on the day of the trip. Dates the departure today, returns a function that puts the date back. */
export const today = (departure) => {
    // The moment stays the same, otherwise the trip overlaps other trips of the vehicle.
    const [date, time] = sql(`select service_date, departure_time from departure where id=${departure}`).split("|"),
        set = (d, t) => sql(`update departure set service_date='${d}', departure_time='${t}' where id=${departure}`);
    set(day(0), "03:0" + G);
    return () => set(date, time);
};
export const deps = async (d, direction = 1, transport = 1) =>
    (await rq("GET", `/departures?date=${d}&directionId=${direction}&transportId=${transport}`)).b;
export const sd = async (t, d, q = "") => (await rq("GET", `/staff/departures?from=${d}&to=${d}${q}`, null, t)).b;
/** Departure key of the administrator panel. */
export const keyOf = (d) => `${d.date}|${d.direction.id - 1}|${d.transport.id - 1}|${d.time}`;
let good = 0,
    all = 0;
export function ok(name, passed, details) {
    all++;
    if (passed) return void good++;
    console.log("✗", name, "=>", JSON.stringify(details ?? null)?.slice(0, 400));
}
export const sec = (name) => e.VERBOSE && console.log("#", name);
export const keys = (o, expected) =>
    Object.keys(o ?? {})
        .sort()
        .join() === [...expected].sort().join();
export function end() {
    console.log(`ИТОГ ${good} из ${all}`);
    process.exit(good === all ? 0 : 1);
}
