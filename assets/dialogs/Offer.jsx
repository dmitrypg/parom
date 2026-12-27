import React from "react";
import { uid } from "../lib/trips.js";

/** The administrator offers the passenger another departure. children choose the day and the route. */
export default function Offer({ item, rows, ready, call, onDone, children }) {
  async function offer(x) {
    if (!confirm("Предложить пассажиру рейс на " + x.time + "?")) return;
    if (await call("offer", { key: x.key, n: item.n, id: item.id, req: uid() }))
      onDone();
  }
  return (
    <>
      <h2>Перенос группы</h2>
      {children}
      {ready &&
        rows
          .filter((x) => x.key !== item.key && !x.closed && x.limit >= item.n)
          .map((x) => (
            <button key={x.key} onClick={() => offer(x)}>
              {x.time} · {x.free} мест
            </button>
          ))}
      <p>Показаны только подходящие рейсы.</p>
    </>
  );
}
