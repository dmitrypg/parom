import React, { useRef, useState } from "react";
import { longDate, longTime } from "../lib/format.js";
import { uid } from "../lib/trips.js";
import DateField from "../ui/DateField";
import Times from "../ui/Times";
import TransportPicker from "../ui/TransportPicker";
import Trip from "../ui/Trip";

/** Moves a ticket to another departure. rows are the departures of the chosen day and transport. */
export default function Rebook({
  item,
  call,
  busy,
  rows,
  ready,
  loading,
  offered,
  type,
  onType,
  day,
  onDay,
  byStaff,
  onDone,
  onBack,
}) {
  const [target, setTarget] = useState(""),
    // One key for one chosen departure: a retry after a lost response returns the same ticket.
    request = useRef("");
  const suits = (x) => x.key !== item.key && x.free >= item.n,
    trip = ready && rows.find((x) => x.key === target && x.free >= item.n);
  async function move() {
    const x = await call("rebook", {
      id: item.id,
      key: trip.key,
      req: request.current,
    });
    if (x) onDone(x.item);
  }
  return (
    <>
      <h2>Перенос на другой рейс</h2>
      <Trip
        title={"Сейчас · билет № " + item.id + " · пассажиров: " + item.n}
        trip={item}
      />
      <TransportPicker
        offered={offered}
        value={type}
        ready={ready}
        onChange={onType}
      />
      <DateField value={day} onChange={onDay} />
      <div className="times">
        {ready ? (
          <Times
            rows={rows}
            current={item.key}
            pressed={(x) => trip?.key === x.key}
            disabled={(x) => busy || !suits(x)}
            onPick={(x) => {
              request.current = uid();
              setTarget(x.key);
            }}
          />
        ) : (
          loading
        )}
      </div>
      {ready && !rows.some(suits) && (
        <p>
          Нет рейса, где хватает мест на всю группу. Выберите другую дату или
          транспорт.
        </p>
      )}
      {trip && (
        <>
          <Trip title="Станет" trip={trip} />
          <p>
            {byStaff ? "Пассажир получит" : "Вы получите"} новый билет с новым
            QR-кодом, номера мест могут измениться. Прежний QR-код перестанет
            действовать.
          </p>
          {byStaff && <p>Согласуйте новый рейс с пассажиром до переноса.</p>}
        </>
      )}
      {item.changeUntil && (
        <p>Перенести можно до {longTime(item.changeUntil)} (МСК).</p>
      )}
      <button className="primary" disabled={busy || !trip} onClick={move}>
        {busy
          ? "Подождите…"
          : trip
            ? "Перенести на " + longDate(trip.d) + ", " + trip.time
            : "Выберите новое время"}
      </button>
      <button className="block" disabled={busy} onClick={onBack}>
        Оставить прежний рейс
      </button>
    </>
  );
}

/** Message after a move. delivery tells if the site sends letters. */
export const rebooked = (ticket, delivery) =>
  !ticket.email
    ? "Билет перенесён. Почты у билета нет: покажите пассажиру новый QR-код или распечатайте билет."
    : delivery
      ? "Билет перенесён. Новый билет придёт на почту."
      : "Билет перенесён.";
