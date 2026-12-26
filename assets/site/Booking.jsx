import React, { useEffect, useState } from "react";
import { seats } from "../lib/format.js";
import { uid } from "../lib/trips.js";
import Counter from "../ui/Counter";
import Submit from "../ui/Submit";
import Times from "../ui/Times";

/**
 * Booking form. route and calendar choose the departures in rows, mail, agreements and captcha are
 * shown to a visitor without a session. request keeps the key of the booking for a repeated attempt.
 */
export default function Booking({
  s,
  ready,
  loading,
  busy,
  notice,
  note,
  selection,
  request,
  route,
  calendar,
  hasTransport,
  mail,
  agreements,
  captcha,
  answered,
  onSubmit,
}) {
  const [n, setN] = useState(1),
    [time, setTime] = useState("09:00");
  const shown = s.rows.some((x) => x.limit >= 0),
    trip = s.rows.find((x) => x.time === time),
    enough = trip && trip.free >= n,
    later = s.rows.find((x) => x.time > time && x.free >= n);
  // The chosen time can be missing on another date or transport.
  useEffect(() => {
    const first = s.rows.find((x) => x.free) || s.rows[0];
    if (ready && first && !trip) setTime(first.time);
  }, [ready, s.rows]);
  useEffect(() => {
    request.current = uid();
  }, [selection, time, n]);
  return (
    <form
      id="book"
      className="card"
      onSubmit={(e) => {
        e.preventDefault();
        if (enough) onSubmit({ key: trip.key, n, req: request.current });
      }}
    >
      {route}
      <div className="pair">
        {calendar}
        <div>
          <b>Количество пассажиров</b>
          <Counter value={n} max={s.max} onChange={setN} />
        </div>
      </div>
      <div>
        <b>
          Время отправления <small>МСК</small>
        </b>
        <div className="times">
          {ready ? (
            <Times
              rows={s.rows}
              pressed={(x) => time === x.time && !!x.free}
              disabled={(x) => !x.free}
              onPick={(x) => setTime(x.time)}
            />
          ) : (
            loading
          )}
        </div>
      </div>
      {ready && hasTransport && !shown && (
        <div className="warn">
          На эту дату рейсов нет. Выберите другую дату.
        </div>
      )}
      {ready && shown && !enough && (
        <div className="warn">
          На {time} не хватает мест для всей группы.{" "}
          {later ? (
            <button type="button" onClick={() => setTime(later.time)}>
              Выбрать {later.time} · {seats(later.free)}
            </button>
          ) : (
            "Выберите другое время или дату."
          )}
        </div>
      )}
      <div className="bottom">
        <div>
          {!s.email ? (
            <>
              {mail}
              {agreements}
            </>
          ) : (
            <b>Билет для {s.email}</b>
          )}
        </div>
        <div>
          {captcha}
          <Submit
            busy={busy}
            busyText="Подождите…"
            disabled={!ready || (!s.email && !answered) || !enough}
          >
            Забронировать места
          </Submit>
        </div>
      </div>
      {notice && <strong role="alert">{notice}</strong>}
      <small>
        {!s.email && "Мы отправим на почту код, он подтвердит бронь. "}
        {note}
      </small>
    </form>
  );
}
