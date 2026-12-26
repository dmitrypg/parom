import React, { useRef } from "react";
import { Download } from "lucide-react";
import { back, live, types } from "../lib/trips.js";
import QR from "../ui/QR";
import TicketInfo from "../ui/TicketInfo";

/** Saves the ticket as a picture: the lines of the card and the QR code under them. */
function save(card, name) {
  const canvas = document.createElement("canvas"),
    ctx = canvas.getContext("2d"),
    image = new Image(),
    lines = card.innerText.split("\n").filter(Boolean);
  canvas.width = 840;
  canvas.height = 1090;
  image.onload = () => {
    ctx.fillStyle = "white";
    ctx.fillRect(0, 0, 840, 1090);
    ctx.fillStyle = "#102a43";
    ctx.font = "24px Arial";
    lines.forEach((x, i) => ctx.fillText(x, 36, 48 + i * 42, 770));
    ctx.drawImage(image, 200, 630, 440, 440);
    const a = document.createElement("a");
    a.download = name + ".png";
    a.href = canvas.toDataURL();
    a.click();
  };
  image.src =
    "data:image/svg+xml;charset=utf-8," +
    encodeURIComponent(
      new XMLSerializer().serializeToString(card.querySelector("svg")),
    );
}

export default function TicketCard({
  item,
  title,
  preview,
  points,
  delivery,
  service,
  admin,
  onResend,
  onRebook,
  onCancel,
  onUnboard,
  onOffer,
  onBack,
}) {
  const card = useRef(),
    // A used or closed ticket has no QR code.
    boardable = live(item) && item.used < item.n,
    arrival = back[item.r] >= 0 && points[back[item.r] * types.length + item.v];
  return (
    <>
      <div className="pass" ref={card}>
        <b>
          {title || "Пролив"}
          {preview && " · ДЕМО · Не для проезда"}
        </b>
        <TicketInfo ticket={item} />
        <p>{points[item.r * types.length + item.v].slice(0, 2).join(" · ")}</p>
        {arrival && <p>Прибытие — {arrival[0]}</p>}
        <p>{[item.source, item.email].filter(Boolean).join(" · ")}</p>
        {boardable && <QR value={item.token} />}
      </div>
      {boardable && (
        <>
          <details>
            <summary>Код для ручной проверки</summary>
            {item.token}
          </details>
          <button
            className="primary"
            onClick={() => save(card.current, item.id)}
          >
            <Download />
            Сохранить билет
          </button>
        </>
      )}
      {service && (
        <button className="block" onClick={() => print()}>
          Распечатать
        </button>
      )}
      {live(item) && item.email && (
        <button className="block" onClick={onResend}>
          Повторить отправку {!delivery && "· демо"}
        </button>
      )}
      {item.changeUntil && (
        <button className="block" onClick={onRebook}>
          Перенести на другой рейс
        </button>
      )}
      {item.cancellable && (
        <button className="block" onClick={onCancel}>
          Отменить бронь
        </button>
      )}
      {admin && live(item) && item.used > 0 && (
        <button
          onClick={() =>
            confirm("Отменить посадку? Билет снова станет действующим.") &&
            onUnboard()
          }
        >
          Отменить посадку
        </button>
      )}
      {admin && live(item) && !item.used && (
        <>
          {item.email && <button onClick={onOffer}>Предложить перенос</button>}
          <button onClick={onCancel}>Аннулировать</button>
        </>
      )}
      <button onClick={onBack}>{service ? "В панель" : "Мои билеты"}</button>
    </>
  );
}
