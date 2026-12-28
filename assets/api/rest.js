import { setNetwork, uid } from "../lib/trips.js";

// REST API /api/v1 for the passenger. The screens work with one state object,
// so each action here runs its request and returns the fresh state.
const ticketStatus = {
    valid: "Действителен",
    partly_used: "Частично погашен",
    used: "Погашен",
    cancelled: "Отменён",
    replaced: "Заменён",
    no_show: "Неявка",
  };

// Browsers can forbid the storage. Then the session lives until the page is reloaded.
const memory = {};
const storage = {
  get(key) {
    try {
      return localStorage.getItem(key);
    } catch {
      return memory[key] ?? null;
    }
  },
  set(key, value) {
    try {
      value === null ? localStorage.removeItem(key) : localStorage.setItem(key, value);
    } catch {
      memory[key] = value;
    }
  },
};

// In demo mode each browser has its own test address.
function testEmail() {
  let email = storage.get("proliv.testEmail");
  if (!email) {
    email = "demo-" + uid().replaceAll("-", "").slice(0, 20) + "@example.test";
    storage.set("proliv.testEmail", email);
  }
  return email;
}

export default function restApi() {
  const tokenKey = "proliv.passenger",
    departureIds = new Map();
  let site, last;

  const token = () => {
    const [value, until] = (storage.get(tokenKey) || "").split("|");
    return value && +until > Date.now() ? value : null;
  };
  const signIn = (x) =>
    storage.set(tokenKey, x.token + "|" + (Date.now() + x.expiresIn * 1000));

  async function request(method, path, body, key) {
    const auth = token(),
      response = await fetch("/api/v1" + path, {
        method,
        headers: {
          ...(body && { "Content-Type": "application/json" }),
          ...(auth && { Authorization: "Bearer " + auth }),
          ...(key && { "Idempotency-Key": key }),
        },
        body: body && JSON.stringify(body),
      }),
      x = response.status === 204 ? null : await response.json();
    if (response.ok) return x;
    if (response.status === 401) {
      storage.set(tokenKey, null);
      throw Object.assign(Error("Сеанс завершён. Войдите снова."), { signedOut: true });
    }
    throw Error([x.error, ...Object.values(x.violations || {})].filter(Boolean).join(". "));
  }
  const get = (path, query) =>
    request(
      "GET",
      path +
        (query
          ? "?" + new URLSearchParams(Object.entries(query).filter(([, x]) => x != null))
          : ""),
    );

  const indexOf = (list, x) => list.findIndex((y) => y.id === x.id);
  const place = (x) => {
    const r = indexOf(site.directions, x.direction),
      v = indexOf(site.transports, x.transport),
      key = [x.date, r, v, x.time].join("|");
    departureIds.set(key, x.id);
    return { key, d: x.date, r, v, time: x.time };
  };
  const ticket = (t) => ({
    ...place(t.departure),
    id: t.number,
    token: t.token,
    email: t.email || "",
    n: t.passengers,
    seats: t.seats,
    used: t.boarded,
    absent: t.absent,
    status: ticketStatus[t.status],
    source: t.source,
    issuer: t.issuer,
    offer: t.offer && place(t.offer).key,
    at: Date.parse(t.createdAt),
    cancellable: t.canCancel,
    missable: t.canMarkAbsence,
    boardingDay: t.boardingDay,
    changeUntil: t.changeUntil && Date.parse(t.changeUntil),
  });
  const flight = (x) => ({
    ...place(x.departure),
    limit: x.seatLimit,
    closed: !x.bookingOpen,
    free: x.freeSeats,
  });

  async function loadSite() {
    if (!site) {
      const [x, directions, transports] = await Promise.all([
        get("/site"),
        get("/directions"),
        get("/transports"),
      ]);
      setNetwork(directions, transports);
      site = x;
    } else site = await get("/site");
  }

  async function load(p) {
    // The first request also gives the ids that the other requests need.
    const fresh = loadSite();
    if (!site) await fresh;
    const session = async () => {
      if (!token()) return null;
      try {
        return await get("/auth/session");
      } catch (e) {
        if (e.signedOut) return null;
        throw e;
      }
    };
    const [me, rows] = await Promise.all([
      session(),
      get("/departures", {
        date: p.d,
        directionId: site.directions[p.r].id,
        transportId: site.transports[p.v].id,
      }),
      fresh,
    ]);
    const tickets = me ? await get("/tickets") : [];
    const points = Array.from(
      { length: site.directions.length * site.transports.length },
      () => Array(9).fill(""),
    );
    for (const x of site.boardingPoints)
      points[
        indexOf(site.directions, x.direction) * site.transports.length +
          indexOf(site.transports, x.transport)
      ] = [
        x.name,
        x.address,
        x.directions,
        x.parking,
        x.parkingHours,
        x.distance,
        x.entrance,
        x.photo,
        x.parkingPhoto,
      ];
    return (last = {
      preview: site.demo,
      delivery: site.mailEnabled,
      title: site.ticketTitle,
      max: site.maxGroup,
      docs: site.documents.map((x) => [x.name, x.url, x.version]),
      points,
      email: me?.email || "",
      role: "",
      rows: rows.map(flight),
      tickets: tickets.map(ticket),
      ...(site.demo && { testEmail: me?.email || testEmail() }),
    });
  }

  // A departure can be missing here only when the page is older than the schedule.
  const departureId = (key) => {
    if (!departureIds.has(key)) throw Error("Рейс не найден. Обновите страницу.");
    return departureIds.get(key);
  };
  const captcha = (p) => p.captcha && { id: p.captcha.id, answer: p.captcha.answer };

  // Each action returns the fields that the screen gets together with the state.
  const actions = {
    async code(p) {
      const [termsVersion, policyVersion] = p.version.split(",").map(Number),
        consent = { terms: p.terms, policy: p.policy, termsVersion, policyVersion };
      return request("POST", "/auth/code", {
        email: p.email,
        captcha: captcha(p),
        consent: p.terms || p.policy ? consent : null,
      });
    },
    async verify(p) {
      signIn(
        await request("POST", "/auth/code/login", {
          email: p.email,
          code: p.code.trim(),
        }),
      );
    },
    async logout() {
      try {
        if (token()) await request("DELETE", "/auth/session");
      } catch (e) {
        if (!e.signedOut) throw e;
      }
      storage.set(tokenKey, null);
    },
    async book(p) {
      const body = {
        departureId: departureId(p.key),
        passengers: p.n,
        point: p.source.slice(0, 200),
      };
      return { item: ticket(await request("POST", "/tickets", body, p.req)) };
    },
    cancel: (p) => request("DELETE", "/tickets/" + p.id),
    resend: (p) => request("POST", "/tickets/" + p.id + "/resend", { token: p.token }),
    async move(p) {
      return {
        item: ticket(await request("POST", "/tickets/" + p.id + "/offer/accept", undefined, p.req)),
      };
    },
    async rebook(p) {
      const body = { departureId: departureId(p.key) };
      return { item: ticket(await request("POST", "/tickets/" + p.id + "/move", body, p.req)) };
    },
    respond: (p) => request("DELETE", "/tickets/" + p.id + "/offer", undefined, p.request),
  };

  return async function call(a, p) {
    if (a === "challenge") {
      const x = await request("POST", "/captcha");
      return { challenge: { id: x.id, src: x.image, key: x.clientKey } };
    }
    if (a === "read") return load(p);
    const result = await actions[a](p);
    try {
      return { ...(await load(p)), ...result };
    } catch (e) {
      // The operation is done, so a failed refresh must not look like a failed operation.
      if (!last) throw e;
      return { ...last, ...result };
    }
  };
}
