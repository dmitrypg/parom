import React, { useState } from "react";
import { Check, ScanLine, X } from "lucide-react";
import { shortDate } from "../lib/format.js";
import signal from "../lib/signal.js";
import Camera from "../ui/Camera";
import Counter from "../ui/Counter";
import TicketInfo from "../ui/TicketInfo";

/** Boarding control: checks a ticket by its QR code and confirms the boarding. */
export default function Control({
  call,
  busy,
  notice,
  clearNotice,
  canRebook,
  onRebook,
  onBack,
}) {
  const [scan, setScan] = useState(false),
    [token, setToken] = useState(""),
    [item, setItem] = useState(null),
    [qty, setQty] = useState(1),
    [verdict, setVerdict] = useState(null);
  async function check(value) {
    setScan(false);
    setItem(null);
    setVerdict(null);
    setToken(value);
    const x = await call("check", { token: value }),
      left = x ? x.item.n - x.item.used : 0,
      good = left > 0 && x.item.boardingDay;
    if (x) {
      setItem(x.item);
      setQty(Math.max(1, left));
    }
    setVerdict(
      good
        ? { ok: true, text: "Билет действителен" }
        : {
            ok: false,
            text: !x
              ? ""
              : left > 0
                ? `Рейс не сегодня: ${shortDate(x.item.d)} в ${x.item.time}`
                : "Все пассажиры уже прошли",
          },
    );
    signal(good);
  }
  async function board() {
    const x = await call("board", { token, used: item.used, n: qty });
    if (x) {
      setItem(x.item);
      setQty(Math.max(1, x.item.n - x.item.used));
      setVerdict({ ok: true, text: "Посадка подтверждена" });
    } else {
      setItem(null);
      setVerdict({ ok: false, text: "" });
    }
    signal(!!x);
  }
  function next() {
    setItem(null);
    setToken("");
    clearNotice();
    setVerdict(null);
    setScan(true);
  }
  return (
    <>
      <h2>Контроль посадки</h2>
      <button onClick={onBack}>Рабочая панель</button>
      <button className="primary" onClick={() => setScan(!scan)}>
        <ScanLine />
        {scan ? "Остановить" : "Сканировать QR-код"}
      </button>
      {scan && <Camera read={check} />}
      {verdict && !busy && (
        <div
          className={"verdict " + (verdict.ok ? "good" : "bad")}
          role="status"
        >
          {verdict.ok ? <Check /> : <X />}
          {verdict.text || notice || "Билет не прошёл проверку"}
        </div>
      )}
      <form
        onSubmit={(e) => {
          e.preventDefault();
          check(token);
        }}
      >
        <label>
          Код из билета
          <input
            value={token}
            required
            onChange={(e) => {
              setItem(null);
              setVerdict(null);
              setToken(e.target.value.trim());
            }}
          />
        </label>
        <button>Проверить билет</button>
      </form>
      {item && (
        <>
          <TicketInfo ticket={item} />
          <h3>Осталось мест — {item.n - item.used}</h3>
          {canRebook(item) && (
            <button onClick={() => onRebook(item)}>
              Перенести на другой рейс
            </button>
          )}
          {item.used < item.n && item.boardingDay && (
            <>
              <Counter value={qty} max={item.n - item.used} onChange={setQty} />
              <button className="primary" disabled={busy} onClick={board}>
                Подтвердить посадку
              </button>
            </>
          )}
        </>
      )}
      {verdict && (
        <button className="block" onClick={next}>
          <ScanLine />
          Следующий билет
        </button>
      )}
      {notice && !verdict && (
        <div role="alert" className="warn">
          {notice}
        </div>
      )}
    </>
  );
}
