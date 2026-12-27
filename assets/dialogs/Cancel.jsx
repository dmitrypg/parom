import React from "react";
import { longTime } from "../lib/format.js";
import Trip from "../ui/Trip";

export default function Cancel({
  item,
  admin,
  delivery,
  busy,
  onKeep,
  onRebook,
  onConfirm,
}) {
  return (
    <>
      <h2>{admin ? "Аннулировать билет?" : "Отменить бронь?"}</h2>
      <Trip title={"Билет № " + item.id} trip={item} />
      <ul>
        <li>
          Билет отменяется целиком. Пассажиров: {item.n}, места:{" "}
          {item.seats.join(", ")}.
        </li>
        <li>Места сразу станут доступны другим пассажирам.</li>
        <li>QR-код перестанет действовать. Вернуть билет нельзя.</li>
        {item.email && delivery && <li>Письмо об отмене придёт на почту.</li>}
      </ul>
      {item.cancellable && item.changeUntil && (
        <p>Отменить можно до {longTime(item.changeUntil)} (МСК).</p>
      )}
      <button className="primary" disabled={busy} onClick={onKeep}>
        Оставить билет
      </button>
      {item.changeUntil && (
        <button className="block" disabled={busy} onClick={onRebook}>
          Перенести на другой рейс
        </button>
      )}
      <button className="block danger" disabled={busy} onClick={onConfirm}>
        {busy ? "Подождите…" : admin ? "Аннулировать билет" : "Отменить бронь"}
      </button>
    </>
  );
}
