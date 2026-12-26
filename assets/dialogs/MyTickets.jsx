import React from "react";
import { LogOut } from "lucide-react";
import { longDate } from "../lib/format.js";
import { live, routes, types, uid } from "../lib/trips.js";

const past = (t) =>
  !live(t) ||
  t.used === t.n ||
  Date.parse(t.d + "T" + t.time + ":00+03:00") < Date.now();

/** Departure that the administrator offers instead of the current one: "day|route|type|time". */
function OfferedTrip({ ticket, call, onMoved }) {
  const [day, r, v, time] = ticket.offer.split("|");
  return (
    <div>
      Предложен перенос · {longDate(day)} · {routes[r]} · {types[v]} · {time}
      <button
        onClick={async () => {
          const x = await call("move", {
            key: ticket.offer,
            id: ticket.id,
            n: ticket.n,
            d: day,
            r: +r,
            v: +v,
            req: uid(),
          });
          if (x) onMoved(x.item);
        }}
      >
        Подтвердить перенос
      </button>
      <button
        onClick={() => call("respond", { id: ticket.id, request: uid() })}
      >
        Отклонить
      </button>
    </div>
  );
}

export default function MyTickets({
  email,
  tickets,
  history,
  onHistory,
  call,
  busy,
  onShow,
  onMoved,
  onRebook,
  onCancel,
  onLogout,
}) {
  const list = tickets.filter((t) => past(t) === history);
  return (
    <>
      <h2>Мои билеты</h2>
      <p>{email}</p>
      <div className="options">
        {["Предстоящие", "История"].map((title, i) => (
          <button
            key={title}
            aria-pressed={history === !!i}
            onClick={() => onHistory(!!i)}
          >
            {title}
          </button>
        ))}
      </div>
      {list.map((t) => (
        <div className="line" key={t.id}>
          <div>
            <b>
              {routes[t.r]} · {types[t.v]}
            </b>
            <p>
              {longDate(t.d)} · {t.time} · {t.n} чел. · {t.status}
            </p>
            <small>{[t.id, t.email].filter(Boolean).join(" · ")}</small>
          </div>
          {t.offer && live(t) && (
            <OfferedTrip ticket={t} call={call} onMoved={onMoved} />
          )}
          {t.changeUntil && (
            <button disabled={busy} onClick={() => onRebook(t)}>
              Перенести
            </button>
          )}
          {t.cancellable && (
            <button disabled={busy} onClick={() => onCancel(t)}>
              Отменить
            </button>
          )}
          <button onClick={() => onShow(t)}>Билет</button>
        </div>
      ))}
      {!list.length && <p>Здесь пока нет билетов.</p>}
      <button onClick={onLogout}>
        <LogOut />
        Выйти
      </button>
    </>
  );
}
