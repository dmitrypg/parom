import { useEffect, useRef, useState } from "react";
import adminApi from "../api/admin.js";
import restApi from "../api/rest.js";
import { back, date, initial, shown, types } from "./trips.js";

// Tickets of the last answer, shown when there is no connection.
const saved = "myTickets";
export const forgetTickets = () => sessionStorage.removeItem(saved);

/**
 * Departures of the chosen day, direction and transport, together with the session and the tickets:
 * the server sends them in one answer. call(action, fields) makes every request of the page.
 */
export function useTrips({ portal, onOffline }) {
  const service = portal !== "passenger",
    [api] = useState(() => (portal === "admin" ? adminApi : restApi())),
    [s, setS] = useState({ ...initial(), rows: [], email: "", role: "" }),
    [trip, setTrip] = useState({ d: "", r: 0, v: 0 }),
    [ready, setReady] = useState(false),
    [busy, setBusy] = useState(false),
    [notice, setNotice] = useState(""),
    lock = useRef(false),
    serial = useRef(0);
  const { d, r, v } = trip,
    place = (route, type) => s.points[route * types.length + type],
    // The site shows a type of transport only in the directions where it has a boarding point.
    offered = types
      .map((_, i) => i)
      .filter((i) => service || (shown.includes(i) && place(r, i)?.[0]));
  const choose = (x) => setTrip((old) => ({ ...old, ...x }));

  async function call(a = "read", extra = {}) {
    const write = a !== "read";
    if (write && lock.current) return;
    if (write) {
      setBusy(true);
      lock.current = true;
      setNotice("");
    }
    const i = ++serial.current;
    try {
      const x = await api(a, { ...trip, ...extra });
      // An older answer must not replace a newer one.
      if (i === serial.current) {
        setS(x);
        if (x.email && !x.role)
          try {
            const { tickets, points, title } = x;
            sessionStorage.setItem(
              saved,
              JSON.stringify({ tickets, points, title }),
            );
          } catch {}
        setReady(true);
      }
      return x;
    } catch (e) {
      setNotice(e.message);
      if (!service && !navigator.onLine && !write) {
        const copy = JSON.parse(sessionStorage.getItem(saved) || "null");
        if (copy) {
          setS({
            ...s,
            ...copy,
            email: "Локальная копия • статус не проверен",
          });
          onOffline();
        }
      }
      if (write && (["book", "rebook", "cancel"].includes(a) || e.signedOut))
        await call("read");
    } finally {
      if (write) {
        lock.current = false;
        setBusy(false);
      }
    }
  }
  /** Loads the departures even when the choice stays the same. */
  function load(x) {
    choose(x);
    setReady(false);
    call("read", x);
  }

  useEffect(() => choose({ d: date(1) }), []);
  useEffect(() => {
    if (d) {
      setReady(false);
      call();
    }
  }, [d, r, v]);
  useEffect(() => {
    if (ready && offered.length && !offered.includes(v))
      choose({ v: offered[0] });
  }, [ready, r, s.points]);

  return {
    api,
    s,
    trip,
    choose,
    load,
    offered,
    point: place(r, v),
    arrival: back[r] >= 0 ? place(back[r], v) : null,
    ready,
    busy,
    notice,
    setNotice,
    call,
  };
}
