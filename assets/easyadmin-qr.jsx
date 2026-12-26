import React, { useEffect, useRef, useState } from "react";
import { createRoot } from "react-dom/client";
import {
  CalendarDays,
  Check,
  ChevronDown,
  Minus,
  Plus,
  ScanLine,
  UsersRound,
  X,
} from "lucide-react";
import { QRCodeSVG } from "qrcode.react";
import "./desk.css";
import "./easyadmin-qr.css";
import adminApi from "./api/admin";
import { date, kinds, live, routes, types, uid } from "./lib/trips.js";

const fmt = (d) =>
    new Date(d + "T12:00").toLocaleDateString("ru", {
      day: "numeric",
      month: "long",
      year: "numeric",
    }),
  plural = (n) =>
    n % 100 >= 11 && n % 100 <= 14
      ? "мест"
      : n % 10 === 1
        ? "место"
        : [2, 3, 4].includes(n % 10)
          ? "места"
          : "мест";

function signal(ok) {
  navigator.vibrate?.(ok ? 120 : [120, 80, 120]);
  try {
    const audio = new AudioContext(),
      tone = audio.createOscillator();
    tone.frequency.value = ok ? 880 : 220;
    tone.connect(audio.destination);
    tone.start();
    tone.stop(audio.currentTime + (ok ? 0.15 : 0.4));
    tone.onended = () => audio.close();
  } catch {}
}

function Camera({ read }) {
  const ref = useRef(),
    [msg, M] = useState("Разрешите доступ к камере");
  useEffect(() => {
    let stream,
      done = false,
      timer;
    (async () => {
      try {
        let decode = (await import("jsqr")).default;
        stream = await navigator.mediaDevices.getUserMedia({
          video: { facingMode: { ideal: "environment" } },
        });
        if (done) {
          stream.getTracks().forEach((x) => x.stop());
          return;
        }
        let el = ref.current;
        el.srcObject = stream;
        await el.play();
        M("Наведите камеру на QR-код");
        let c = document.createElement("canvas"),
          ctx = c.getContext("2d", { willReadFrequently: true });
        timer = setInterval(() => {
          if (done || !el.videoWidth) return;
          c.width = el.videoWidth;
          c.height = el.videoHeight;
          ctx.drawImage(el, 0, 0);
          let q = decode(
            ctx.getImageData(0, 0, c.width, c.height).data,
            c.width,
            c.height,
          );
          if (q) {
            clearInterval(timer);
            read(q.data);
          }
        }, 240);
      } catch {
        M("Камера недоступна. Введите код вручную.");
      }
    })();
    return () => {
      done = true;
      clearInterval(timer);
      stream?.getTracks().forEach((x) => x.stop());
    };
  }, []);
  return (
    <>
      <video muted playsInline ref={ref} />
      <p>{msg}</p>
    </>
  );
}

function App() {
  const dialog = useRef(),
    dateInput = useRef(),
    moveReq = useRef(""),
    lock = useRef(false);
  const [busy, setBusy] = useState(false),
    [notice, setNotice] = useState(""),
    [ready, setReady] = useState(false),
    [rows, setRows] = useState([]),
    [d, setDay] = useState(date(1)),
    [r, setRoute] = useState(0),
    [v, setType] = useState(0),
    [modal, setModal] = useState(""),
    [token, setToken] = useState(""),
    [qty, setQty] = useState(1),
    [scan, setScan] = useState(false),
    [item, setItem] = useState(null),
    [verdict, setVerdict] = useState(null),
    [target, setTarget] = useState("");

  async function call(a, extra = {}) {
    const write = a !== "read";
    if (write && lock.current) return;
    if (write) {
      setBusy(true);
      lock.current = true;
      setNotice("");
    }
    try {
      const x = await adminApi(a, {
        d,
        r,
        v,
        desk: true,
        ...extra,
      });
      if (x.rows) setRows(x.rows);
      return x;
    } catch (e) {
      setNotice(e.message);
      return null;
    } finally {
      if (write) {
        lock.current = false;
        setBusy(false);
      }
    }
  }

  function open(next) {
    setModal(next);
    setNotice("");
    setScan(false);
    setVerdict(null);
  }

  useEffect(() => {
    call("read").then((x) => x && setReady(true));
  }, []);

  useEffect(() => {
    if (!dialog.current) return;
    if (modal) {
      dialog.current.showModal();
      dialog.current.scrollTop = 0;
    } else dialog.current.close();
  }, [modal]);

  async function check(value) {
    setScan(false);
    setItem(null);
    setVerdict(null);
    setToken(value);
    let x = await call("check", { token: value }),
      left = x ? x.item.n - x.item.used : 0;
    if (x) {
      setItem(x.item);
      setQty(Math.max(1, left));
    }
    setVerdict(
      left > 0
        ? { ok: true, text: "Билет действителен" }
        : { ok: false, text: x ? "Все пассажиры уже прошли" : "" },
    );
    signal(left > 0);
  }

  function next() {
    setItem(null);
    setToken("");
    setNotice("");
    setVerdict(null);
    setScan(true);
  }

  function startControl() {
    setItem(null);
    setToken("");
    open("control");
  }

  function startRebook(t) {
    setItem(t);
    setRoute(t.r);
    setType(t.v);
    setDay(t.d);
    setTarget("");
    setReady(false);
    open("rebook");
    call("read", { d: t.d, r: t.r, v: t.v }).then((x) => x && setReady(true));
  }

  const newTrip = item && rows.find((x) => x.key === target && x.free >= item.n);
  const canRebook = item && item.status === "Действителен" && live(item);

  if (!ready && !modal) return <p>{notice || "Загружаем QR-контроль…"}</p>;

  return (
    <div className="workspace proliv-qr">
      <section className="panel">
        <p>
          Для сканирования разрешите доступ к камере или введите код билета
          вручную.
        </p>
        <button className="cta" onClick={startControl}>
          <ScanLine />
          Проверить билет
        </button>
      </section>
      <dialog ref={dialog} onCancel={() => open("")}>
        <button className="close" aria-label="Закрыть" onClick={() => open("")}>
          <X />
        </button>
        {modal === "control" && (
          <>
            <h2>Контроль посадки</h2>
            <button onClick={() => open("")}>Рабочая панель</button>
            <button className="primary" onClick={() => setScan(!scan)}>
              <ScanLine />
              {scan ? "Остановить" : "Сканировать QR-код"}
            </button>
            {scan && <Camera read={check} />}
            {verdict && !busy && (
              <div className={"verdict " + (verdict.ok ? "good" : "bad")} role="status">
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
                <h2>{routes[item.r]}</h2>
                <p>
                  {types[item.v]} · {fmt(item.d)} в {item.time}
                </p>
                <strong>
                  {item.status} · № {item.id}
                </strong>
                <p>
                  Пассажиров — {item.n} · Места — {item.seats.join(", ")}
                </p>
                <h3>Осталось мест — {item.n - item.used}</h3>
                {canRebook && (
                  <button onClick={() => startRebook(item)}>
                    Перенести на другой рейс
                  </button>
                )}
                {item.used < item.n && (
                  <>
                    <div className="field count">
                      <UsersRound />
                      <span>
                        {qty} {qty === 1 ? "пассажир" : qty < 5 ? "пассажира" : "пассажиров"}
                      </span>
                      <button
                        aria-label="Уменьшить"
                        type="button"
                        disabled={qty <= 1}
                        onClick={() => setQty(qty - 1)}
                      >
                        <Minus />
                      </button>
                      <button
                        type="button"
                        aria-label="Увеличить"
                        disabled={qty >= item.n - item.used}
                        onClick={() => setQty(qty + 1)}
                      >
                        <Plus />
                      </button>
                    </div>
                    <button
                      className="primary"
                      disabled={busy}
                      onClick={async () => {
                        let x = await call("board", {
                          token,
                          used: item.used,
                          n: qty,
                        });
                        if (x) {
                          setItem(x.item);
                          setQty(Math.max(1, x.item.n - x.item.used));
                          setVerdict({ ok: true, text: "Посадка подтверждена" });
                        } else {
                          setItem(null);
                          setVerdict({ ok: false, text: "" });
                        }
                        signal(!!x);
                      }}
                    >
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
          </>
        )}
        {modal === "rebook" && item && (
          <>
            <h2>Перенос на другой рейс</h2>
            <div className="trip">
              <small>
                Сейчас · билет № {item.id} · пассажиров: {item.n}
              </small>
              <b>{routes[item.r]}</b>
              <span>
                {types[item.v]} · {fmt(item.d)} в {item.time}
              </span>
            </div>
            <div>
              <b>Вид транспорта</b>
              <div className="options transport">
                {types.map((name, i) => (
                  <button
                    key={name}
                    type="button"
                    aria-pressed={v === i}
                    onClick={() => {
                      setType(i);
                      setTarget("");
                      setReady(false);
                      call("read", { d, r, v: i }).then((x) => x && setReady(true));
                    }}
                  >
                    {kinds[i] ? <img src={kinds[i]} alt="" /> : null}
                    {name}
                  </button>
                ))}
              </div>
            </div>
            <label>
              Дата поездки
              <div
                className="field date"
                onClick={(e) => {
                  if (e.target !== dateInput.current) dateInput.current?.showPicker?.();
                }}
              >
                <CalendarDays />
                {d && fmt(d)}{" "}
                <small>
                  {d &&
                    new Date(d + "T12:00").toLocaleDateString("ru", {
                      weekday: "long",
                    })}
                </small>
                <ChevronDown />
                <input
                  aria-label="Дата поездки"
                  ref={dateInput}
                  type="date"
                  min={date()}
                  value={d}
                  onChange={(e) => {
                    if (!e.target.value) return;
                    setDay(e.target.value);
                    setTarget("");
                    setReady(false);
                    call("read", { d: e.target.value, r, v }).then(
                      (x) => x && setReady(true),
                    );
                  }}
                />
              </div>
            </label>
            <div className="times">
              {!ready
                ? "Загрузка рейсов…"
                : rows
                    .filter((x) => x.limit >= 0)
                    .map((x) => (
                      <button
                        type="button"
                        key={x.key}
                        aria-pressed={newTrip?.key === x.key}
                        disabled={busy || x.key === item.key || x.free < item.n}
                        onClick={() => {
                          moveReq.current = uid();
                          setTarget(x.key);
                        }}
                      >
                        {x.time}
                        <small>
                          {x.key === item.key
                            ? "Текущий"
                            : x.closed
                              ? "Закрыто"
                              : x.free
                                ? x.free + " " + plural(x.free)
                                : "Нет мест"}
                        </small>
                      </button>
                    ))}
            </div>
            {ready && !rows.some((x) => x.key !== item.key && x.free >= item.n) && (
              <p>
                Нет рейса, где хватает мест на всю группу. Выберите другую дату или
                транспорт.
              </p>
            )}
            {newTrip && (
              <>
                <div className="trip">
                  <small>Станет</small>
                  <b>{routes[newTrip.r]}</b>
                  <span>
                    {types[newTrip.v]} · {fmt(newTrip.d)} в {newTrip.time}
                  </span>
                </div>
                <p>
                  Пассажир получит новый билет с новым QR-кодом, номера мест могут
                  измениться. Прежний QR-код перестанет действовать.
                </p>
                <p>Согласуйте новый рейс с пассажиром до переноса.</p>
              </>
            )}
            <button
              className="primary"
              disabled={busy || !newTrip}
              onClick={async () => {
                const x = await call("rebook", {
                  id: item.id,
                  key: newTrip.key,
                  req: moveReq.current,
                });
                if (!x) return;
                setItem(x.item);
                open("ticket");
                setNotice(
                  !x.item.email
                    ? "Билет перенесён. Почты у билета нет: покажите пассажиру новый QR-код или распечатайте билет."
                    : "Билет перенесён. Новый билет придёт на почту.",
                );
              }}
            >
              {busy
                ? "Подождите…"
                : newTrip
                  ? "Перенести на " + fmt(newTrip.d) + ", " + newTrip.time
                  : "Выберите новое время"}
            </button>
            <button className="block" disabled={busy} onClick={() => open("")}>
              Оставить прежний рейс
            </button>
          </>
        )}
        {modal === "ticket" && item && (
          <div className="pass">
            <h2>{routes[item.r]}</h2>
            <p>
              {types[item.v]} · {fmt(item.d)} в {item.time}
            </p>
            <strong>
              {item.status} · № {item.id}
            </strong>
            {item.token && <QRCodeSVG value={item.token} size={240} level="M" marginSize={4} />}
            <button className="block" onClick={() => open("")}>
              Рабочая панель
            </button>
          </div>
        )}
        {notice && !(modal === "control" && verdict) && (
          <div role="alert" className="warn">
            {notice}
          </div>
        )}
      </dialog>
    </div>
  );
}

createRoot(document.getElementById("qr-root")).render(<App />);
