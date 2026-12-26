"use client";
import Desk from "./Desk";
import "./desk.css";
import React, { useEffect, useRef, useState } from "react";
import {
  Ship,
  TrainFront,
  Sailboat,
  UserRound,
  Phone,
  Ticket,
  CalendarDays,
  UsersRound,
  Minus,
  Plus,
  Clock3,
  Mail,
  ChevronDown,
  X,
  MapPin,
  ScanLine,
  ParkingCircle,
  Check,
  ShieldCheck,
  Menu,
  Waves,
  Settings,
  Download,
  LogOut,
  Compass,
  BookOpen,
} from "lucide-react";
import { QRCodeSVG } from "qrcode.react";
import SmartCaptcha from "./Captcha";
import adminApi from "./api/admin";
import restApi from "./api/rest";
import { routes, types, kinds, back, initial, date, uid, live } from "./lib/trips.js";
const icons = { ferry: Ship, train: TrainFront, boat: Sailboat },
  fmt = (d) =>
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
const clock = (t) =>
  new Date(t).toLocaleString("ru", {
    timeZone: "Europe/Moscow",
    day: "numeric",
    month: "long",
    hour: "2-digit",
    minute: "2-digit",
  });
const stepIcons = {
  calendar: CalendarDays,
  ticket: Ticket,
  clock: Clock3,
  scan: ScanLine,
};
const emptyContent = {
  contacts: [],
  steps: [],
  blocks: {},
  announcements: [],
  faq: [],
};
// A short signal for the employee who looks at the passenger and not at the screen.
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
function QR({ value }) {
  return <QRCodeSVG value={value} size={240} level="M" marginSize={4} />;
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
export default function App({ portal = "passenger" }) {
  const service = portal !== "passenger",
    staffMode = portal === "staff",
    [api] = useState(() => (portal === "admin" ? adminApi : restApi(portal)));
  const [s, S] = useState({ ...initial(), rows: [], email: "", role: "" }),
    [d, D] = useState(""),
    [r, R] = useState(0),
    [v, V] = useState(0),
    [n, N] = useState(1),
    [time, T] = useState("09:00"),
    [modal, M] = useState(""),
    [email, E] = useState(""),
    [terms, A] = useState(false),
    [policy, P] = useState(false),
    [captcha, C] = useState(false),
    [code, K] = useState(""),
    [item, I] = useState(null),
    [notice, H] = useState(""),
    [busy, B] = useState(false),
    [tab, L] = useState(0),
    [token, U] = useState(""),
    [qty, Q] = useState(1),
    [scan, Z] = useState(false),
    [search, F] = useState(""),
    [source, G] = useState(""),
    [content, setContent] = useState(emptyContent),
    [now, setNow] = useState(Date.now()),
    [verdict, setVerdict] = useState(null),
    [contact, W] = useState(false),
    [history, Y] = useState(false),
    [reg, J] = useState(false),
    [ready, O] = useState(false),
    // Departure chosen for moving a ticket.
    [target, setTarget] = useState("");
  const req = useRef(""),
    serial = useRef(0),
    dialog = useRef(),
    lock = useRef(false),
    dateInput = useRef(),
    // Booking that waits for the code from the letter.
    pending = useRef(null),
    // One key for one chosen departure: a retry after a lost response returns the same ticket.
    moveReq = useRef("");
  const point = s.points[r * types.length + v],
    arrival = back[r] >= 0 ? s.points[back[r] * types.length + v] : null,
    // The site shows a type of transport only in the directions where it has a boarding point.
    offered = types
      .map((_, i) => i)
      .filter((i) => service || s.points[r * types.length + i]?.[0]),
    f = s.rows.find((x) => x.time === time),
    alt = s.rows.find((x) => x.time > time && x.free >= n),
    admin = portal === "admin" && !!s.role,
    // A used or closed ticket has no QR code.
    boardable = item && live(item) && item.used < item.n,
    newTrip = item && s.rows.find((x) => x.key === target && x.free >= item.n);
  useEffect(() => {
    if (admin && new URLSearchParams(location.search).get("easyadmin") === "1")
      location.replace("/admin/easyadmin");
  }, [admin]);
  function open(x) {
    if (modal === "admin" && x !== "admin") call("read");
    M(x);
    H("");
    W(false);
    Z(false);
    setVerdict(null);
    if (!x) pending.current = null;
    if (x === "login") {
      A(false);
      P(false);
      C(false);
      J(false);
    }
  }
  async function call(a = "read", extra = {}) {
    let write = a !== "read";
    if (write && lock.current) return;
    if (write) {
      B(true);
      lock.current = true;
      H("");
    }
    const i = ++serial.current;
    try {
      const x = await api(a, {
        d,
        r,
        v,
        n,
        email,
        terms,
        policy,
        captcha: captcha ? { id: captcha.id, answer: captcha.answer } : null,
        source,
        version: s.docs
          .slice(0, 2)
          .map((x) => x[2])
          .join(),
        ...extra,
      });
      if (i === serial.current) {
        S(x); if (x.testEmail && !service) E(x.testEmail);
        if (x.email && !x.role)
          try {
            sessionStorage.setItem(
              "myTickets",
              JSON.stringify({
                tickets: x.tickets,
                points: x.points,
                title: x.title,
              }),
            );
          } catch {}
        O(true);
      }
      return x;
    } catch (e) {
      H(e.message);
      if (!service && !navigator.onLine && a === "read") {
        let cache = JSON.parse(sessionStorage.getItem("myTickets") || "null");
        if (cache) {
          S({ ...s, ...cache, email: "Локальная копия • статус не проверен" });
          open("mine");
        }
      }
      if (["code", "password"].includes(a)) C(false);
      if (write && (["book", "rebook", "cancel"].includes(a) || e.signedOut)) await call("read");
    } finally {
      if (write) {
        lock.current = false;
        B(false);
      }
    }
  }
  useEffect(() => {
    D(date(1));
    G(new URLSearchParams(location.search).get("point") || "");
    if (service) return;
    // Booking works without the texts, so an error here is not shown.
    fetch("/api/v1/content")
      .then((x) => (x.ok ? x.json() : emptyContent))
      .then((x) => setContent({ ...emptyContent, ...x }), () => {});
    let timer = setInterval(() => setNow(Date.now()), 30000);
    return () => clearInterval(timer);
  }, []);
  useEffect(() => {
    if (d) {
      O(false);
      call();
    }
  }, [d, r, v]);
  // The chosen time can be missing on another date or transport.
  useEffect(() => {
    const first = s.rows.find((x) => x.free) || s.rows[0];
    if (ready && first && !f) T(first.time);
  }, [ready, s.rows]);
  useEffect(() => {
    if (ready && offered.length && !offered.includes(v)) V(offered[0]);
  }, [ready, r, s.points]);
  useEffect(() => {
    req.current = uid();
  }, [d, r, v, time, n, email]);
  useEffect(() => {
    if (modal) {
      dialog.current.showModal();
      dialog.current.scrollTop = 0;
    } else dialog.current.close();
  }, [modal]);
  async function account(a, extra = {}, dest = "") {
    if (await call(a, extra)) {
      sessionStorage.removeItem("myTickets");
      await call();
      A(false);
      P(false);
      C(false);
      if (service) E("");
      L(0);
      I(null);
      open(dest);
    }
  }
  const docs = (i) => (
    <a href={s.docs[i][1]} download={s.docs[i][0] + ".pdf"}>
      {s.docs[i][0]}
    </a>
  );
  const agreements = (
    <div className="checks">
      <label>
        <input
          required
          type="checkbox"
          checked={terms}
          onChange={(e) => A(e.target.checked)}
        />{" "}
        <span>Принимаю {docs(0)}</span>
      </label>
      <label>
        <input
          required
          type="checkbox"
          checked={policy}
          onChange={(e) => P(e.target.checked)}
        />
        <span>Соглашаюсь на обработку персональных данных · {docs(1)}</span>
      </label>
    </div>
  );
  const challengeSeq = useRef(0);
  const purpose = service ? "password" : "code";
  async function refresh() {
    const seq = ++challengeSeq.current;
    try {
      const x = await api("challenge", { d, r, v, purpose });
      if (seq === challengeSeq.current)
        C({ ...x.challenge, purpose, answer: "" });
    } catch (e) {
      H(e.message);
    }
  }
  useEffect(() => {
    if (
      d &&
      (!captcha || captcha.purpose !== purpose) &&
      ((!modal && ready && (service ? !s.role : !s.email)) || modal === "login")
    )
      refresh();
  }, [!!d, !!captcha, modal, purpose, ready, s.email, s.role]);
  const cap = captcha?.key ? (
    <SmartCaptcha
      key={captcha.id}
      sitekey={captcha.key}
      onToken={(answer) => C((x) => ({ ...x, answer }))}
      onError={H}
    />
  ) : (
    <div className="challenge">
      {captcha && captcha.purpose === purpose ? (
        <>
          <img src={captcha.src} alt="Четыре цифры" />
          <input
            required
            aria-label="Код с картинки"
            placeholder="Код с картинки"
            inputMode="numeric"
            pattern="[0-9]{4}"
            maxLength={4}
            autoComplete="off"
            value={captcha.answer}
            onChange={(e) => C({ ...captcha, answer: e.target.value })}
          />
        </>
      ) : (
        <span>Проверочный код</span>
      )}
      <button type="button" onClick={refresh} title="Новый код">
        ↻
      </button>
    </div>
  );
  const loading =
    notice && !busy ? (
      <button
        type="button"
        onClick={() => {
          H("");
          call();
        }}
      >
        Повторить
      </button>
    ) : (
      "Загрузка рейсов…"
    );
  const mail = (
    <label>
      {s.preview ? "Тестовая почта" : "Электронная почта"}
      <div className="field">
        <Mail />
        <input
          required
          type="email"
          readOnly={s.preview}
          autoComplete="email"
          placeholder={s.preview ? "Тестовый адрес" : "name@example.ru"}
          value={email}
          onChange={(e) => E(e.target.value)}
        />
      </div>
    </label>
  );
  const transportPicker = (
    <div>
      <b>Вид транспорта</b>
      <div className="options transport">
        {offered.map((i) => {
          let Icon = icons[kinds[i]],
            x = types[i];
          return (
            <button
              key={x}
              type="button"
              aria-pressed={v === i}
              onClick={() => V(i)}
            >
              {Icon && <Icon />}
              {x}
            </button>
          );
        })}
      </div>
      {ready && !offered.length && (
        <div className="warn">По этому направлению рейсов нет.</div>
      )}
    </div>
  );
  const selectors = (
    <div className="pair">
      <div>
        <b>Направление</b>
        <div className="options">
          {routes.map((x, i) => (
            <button
              type="button"
              key={x}
              aria-pressed={r === i}
              onClick={() => R(i)}
            >
              {x}
            </button>
          ))}
        </div>
      </div>
      {transportPicker}
    </div>
  );
  const calendar = (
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
          onChange={(e) => e.target.value && D(e.target.value)}
        />
      </div>
    </label>
  );
  const counters = (x, set, max) => (
    <div className="field count">
      <UsersRound />
      <span>
        {x} {x === 1 ? "пассажир" : x < 5 ? "пассажира" : "пассажиров"}
      </span>
      <button
        aria-label="Уменьшить"
        type="button"
        disabled={x <= 1}
        onClick={() => set(x - 1)}
      >
        <Minus />
      </button>
      <button
        type="button"
        aria-label="Увеличить"
        disabled={x >= max}
        onClick={() => set(x + 1)}
      >
        <Plus />
      </button>
    </div>
  );
  function show(t) {
    I(t);
    open("ticket");
  }
  const resend = async (t) => {
    if (await call("resend", { token: t.token, id: t.id }))
      H(
        s.delivery
          ? "Копия добавлена в очередь"
          : "Демо • копия добавлена в очередь, отправка отключена",
      );
  };
  function startRebook(t) {
    I(t);
    R(t.r);
    V(t.v);
    D(t.d);
    setTarget("");
    O(false);
    open("rebook");
    call("read", { d: t.d, r: t.r, v: t.v });
  }
  function startCancel(t) {
    I(t);
    open("cancel");
  }
  const trip = (title, t) => (
    <div className="trip">
      <small>{title}</small>
      <b>{routes[t.r]}</b>
      <span>
        {types[t.v]} · {fmt(t.d)} в {t.time}
      </span>
    </div>
  );
  const ticket = (t) => (
    <>
      <h2>{routes[t.r]}</h2>
      <p>
        {types[t.v]} · {fmt(t.d)} в {t.time}
      </p>
      <strong>
        {t.status} · № {t.id}
      </strong>
      <p>
        Пассажиров — {t.n} · Места — {t.seats.join(", ")}
      </p>
    </>
  );
  function save() {
    let c = document.createElement("canvas");
    c.width = 840;
    c.height = 1090;
    let ctx = c.getContext("2d"),
      im = new Image();
    let lines = dialog.current
      .querySelector(".pass")
      .innerText.split("\n")
      .filter(Boolean);
    im.onload = () => {
      ctx.fillStyle = "white";
      ctx.fillRect(0, 0, 840, 1090);
      ctx.fillStyle = "#102a43";
      ctx.font = "24px Arial";
      lines.forEach((l, i) => ctx.fillText(l, 36, 48 + i * 42, 770));
      ctx.drawImage(im, 200, 630, 440, 440);
      let a = document.createElement("a");
      a.download = item.id + ".png";
      a.href = c.toDataURL();
      a.click();
    };
    im.src =
      "data:image/svg+xml;charset=utf-8," +
      encodeURIComponent(
        new XMLSerializer().serializeToString(
          dialog.current.querySelector(".pass svg"),
        ),
      );
  }
  async function check(value) {
    Z(false);
    I(null);
    setVerdict(null);
    U(value);
    let x = await call("check", { token: value }),
      left = x ? x.item.n - x.item.used : 0;
    if (x) {
      I(x.item);
      Q(Math.max(1, left));
    }
    setVerdict(
      left > 0
        ? { ok: true, text: "Билет действителен" }
        : { ok: false, text: x ? "Все пассажиры уже прошли" : "" },
    );
    signal(left > 0);
  }
  function next() {
    I(null);
    U("");
    H("");
    setVerdict(null);
    Z(true);
  }
  const tripList = (list) =>
    list.length ? (
      list.map((t) => (
        <div className="line" key={t.id}>
          <div>
            <b>
              {routes[t.r]} · {types[t.v]}
            </b>
            <p>
              {fmt(t.d)} · {t.time} · {t.n} чел. · {t.status}
            </p>
            <small>
              {[t.id, t.email].filter(Boolean).join(" · ")}
            </small>
          </div>
          {t.offer && live(t) && !admin && (
            <div>
              Предложен перенос · {fmt(t.offer.slice(0, 10))} · {routes[t.offer[11]]}{" "}
              · {types[t.offer[13]]} · {t.offer.slice(-5)}
              <button
                onClick={async () => {
                  let [day, dr, vt] = t.offer.split("|");
                  let y = await call("move", {
                    key: t.offer,
                    id: t.id,
                    n: t.n,
                    d: day,
                    r: +dr,
                    v: +vt,
                    req: uid(),
                  });
                  if (y) {
                    show(y.item);
                    call();
                  }
                }}
              >
                Подтвердить перенос
              </button>
              <button
                onClick={() => call("respond", { id: t.id, request: uid() })}
              >
                Отклонить
              </button>
            </div>
          )}
          {t.changeUntil && (
            <button disabled={busy} onClick={() => startRebook(t)}>
              Перенести
            </button>
          )}
          {t.cancellable && (
            <button disabled={busy} onClick={() => startCancel(t)}>
              Отменить
            </button>
          )}
          <button onClick={() => show(t)}>Билет</button>
        </div>
      ))
    ) : (
      <p>Здесь пока нет билетов.</p>
    );
  const hint = s.preview && (
    <div className="hint">
      Тестовая почта назначена этому браузеру. Используйте только вымышленные данные.{" "}
      {!s.delivery && "Письма не отправляются."}
    </div>
  );
  const blocks = content.blocks;
  const contactList = (place) =>
    content.contacts
      .filter((x) => x.places.includes(place))
      .map((x) => (
        <div key={x.id}>
          {x.title && <small>{x.title}</small>}
          <b>{x.url ? <a href={x.url}>{x.value}</a> : x.value}</b>
          {x.hours && <p>{x.hours}</p>}
        </div>
      ));
  async function book(booking) {
    let x = await call("book", booking);
    if (!x) return false;
    req.current = uid();
    show(x.item);
    return true;
  }
  const submit = (text, disabled = false) => (
    <button className="primary" disabled={busy || disabled}>
      {busy ? "Подождите…" : text}
    </button>
  );
  const field = (title, name, value, type = "text") => (
    <label key={name}>
      {title}
      <input
        type={type}
        name={name}
        defaultValue={value}
        required={type !== "url"}
        min="0"
      />
    </label>
  );
  const form = (e) => {
    e.preventDefault();
    return Object.fromEntries(new FormData(e.currentTarget));
  };
  const update = async (a, data) => {
    if (await call(a, data)) H("Изменения сохранены");
  };
  const passwordForm = (
    <form
      className="passwordForm"
      onSubmit={async (e) => {
        e.preventDefault();
        const values = new FormData(e.currentTarget);
        const login = {
            email: values.get("username"),
            password: values.get("password"),
          },
          x = await call("password", login);
        if (!x) return;
        C(false);
        if (x.next === "code") {
          E(login.email);
          K(x.code);
          return open("code");
        }
        await call();
        open("admin");
      }}
    >
      <label>
        Электронная почта
        <input
          type="email"
          name="username"
          required
          autoComplete="username"
          defaultValue={email}
          placeholder="name@example.ru"
        />
      </label>
      <label>
        Пароль
        <input
          name="password"
          type="password"
          autoComplete="current-password"
          maxLength={128}
          required
          placeholder="Введите пароль"
        />
      </label>
      {cap}
      {submit("Войти", !captcha?.answer)}
    </form>
  );
  const signIn = "login";
  const directOpened = useRef(false);
  useEffect(() => {
    if (!ready || service || directOpened.current) return;
    directOpened.current = true;
    if (new URLSearchParams(location.search).get("cabinet") === "1")
      open(s.email ? "mine" : signIn);
  }, [ready, service, s.email, signIn]);
  return (
    <>
      {service ? (
        <section className="portal">
          <div className="portalCard">
            <div className="brand">
              <span>
                <Waves />
              </span>{" "}
              Пролив
            </div>
            {staffMode ? <ScanLine /> : <Settings />}
            <h1>
              {staffMode ? "Рабочее место сотрудника" : "Панель администратора"}
            </h1>
            <p>
              {staffMode
                ? "Оформление билетов, резервы и контроль посадки"
                : "Рейсы, транспорт, лимиты и управление сайтом"}
            </p>
            {!ready ? (
              <p>Проверяем сеанс…</p>
            ) : s.role ? (
              <>
                <button className="primary" onClick={() => open("admin")}>
                  Продолжить работу
                </button>
                {admin && <a href="/admin/easyadmin">EasyAdmin</a>}
                <button className="block" onClick={() => account("logout")}>
                  Выйти
                </button>
              </>
            ) : (
              <>
                <small>Вход для персонала</small>
                {passwordForm}
              </>
            )}
            {notice && !modal && <p role="alert">{notice}</p>}
          </div>
        </section>
      ) : (
        <>
          <header>
            <nav>
              <button className="brand" onClick={() => window.scrollTo(0, 0)}>
                <span>
                  <Waves />
                </span>
                Пролив
              </button>
              <button
                className="active"
                onClick={() => document.getElementById("book").scrollIntoView()}
              >
                Бронирование
              </button>
              <button
                onClick={() => {
                  if (s.email) call();
                  open(s.email ? "mine" : signIn);
                }}
              >
                <Ticket />
                Мои билеты
              </button>
              <button
                className="user"
                onClick={() => open(s.email ? "mine" : signIn)}
              >
                <UserRound />
                {s.email ? (
                  s.role || "Кабинет"
                ) : (
                  <>
                    {" "}
                    <span>Регистрация / </span>Вход
                  </>
                )}
              </button>
              <button className="contacts" onClick={() => W(!contact)}>
                <Phone />
                Контакты
                <ChevronDown />
              </button>
              {contact && (
                <aside>
                  {contactList("header")}
                  {s.preview && <small>Условные контакты</small>}
                </aside>
              )}
            </nav>
          </header>
          {content.announcements
            .filter((x) => !x.endsAt || Date.parse(x.endsAt) > now)
            .map((x) => (
              <div className="announcement" role="status" key={x.id}>
                {x.text}
              </div>
            ))}
          <section className="hero">
            <div>
              <h1>{blocks.hero?.title}</h1>
              <p>
                {s.preview
                  ? "Тестовый режим · билеты не действуют"
                  : blocks.hero?.text}
              </p>
            </div>
          </section>
          <main>
            <form
              id="book"
              className="card"
              onSubmit={async (e) => {
                e.preventDefault();
                if (!f || f.free < n) return;
                const booking = { key: f.key, n, req: req.current };
                if (s.email) return book(booking);
                let x = await call("code");
                if (!x) return;
                C(false);
                K(x.code);
                open("code");
                pending.current = booking;
              }}
            >
              {selectors}
              <div className="pair">
                {!["admin", "move", "rebook"].includes(modal) && calendar}
                <div>
                  <b>Количество пассажиров</b>
                  {counters(n, N, s.max)}
                </div>
              </div>
              <div>
                <b>
                  Время отправления <small>МСК</small>
                </b>
                <div className="times">
                  {ready
                    ? s.rows
                        .filter((x) => x.limit >= 0)
                        .map((x) => (
                          <button
                            type="button"
                            key={x.key}
                            aria-pressed={time === x.time && !!x.free}
                            disabled={!x.free}
                            onClick={() => T(x.time)}
                          >
                            {x.time}
                            <small>
                              {x.closed
                                ? "Закрыто"
                                : x.free
                                  ? x.free + " " + plural(x.free)
                                  : "Нет мест"}
                            </small>
                          </button>
                        ))
                    : loading}
                </div>
              </div>
              {ready && offered.length > 0 && !s.rows.some((x) => x.limit >= 0) && (
                <div className="warn">На эту дату рейсов нет. Выберите другую дату.</div>
              )}
              {ready && s.rows.some((x) => x.limit >= 0) && (!f || f.free < n) && (
                <div className="warn">
                  На {time} не хватает мест для всей группы.{" "}
                  {alt ? (
                    <button type="button" onClick={() => T(alt.time)}>
                      Выбрать {alt.time} · {alt.free} {plural(alt.free)}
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
                  {!modal && !s.email && cap}
                  {submit(
                    "Забронировать места",
                    !ready || (!s.email && !captcha?.answer) || !f || n > f.free,
                  )}
                </div>
              </div>
              {notice && !modal && <strong role="alert">{notice}</strong>}
              <small>
                {!s.email && "Мы отправим на почту код, он подтвердит бронь. "}
                {blocks.booking_note?.text}
              </small>
            </form>
            {hint && <div className="demo">{hint}</div>}
            {content.steps.length > 0 && blocks.steps && (
              <>
                <h2>{blocks.steps.title}</h2>
                <section className="steps">
                  {content.steps.map((x) => {
                    let Icon = stepIcons[x.icon];
                    return (
                      <article key={x.id}>
                        {Icon && <Icon />}
                        {x.text}
                      </article>
                    );
                  })}
                </section>
              </>
            )}
            {blocks.boarding && <h2>{blocks.boarding.title}</h2>}
            <section className="pair card info">
              <div>
                <MapPin />
                <h3>{point?.[0]}</h3>
                {point?.[1] && <b>{point[1]}</b>}
                {point?.[2] && <p>{point[2]}</p>}
                {arrival?.[0] && (
                  <p>Прибытие: {arrival.slice(0, 2).filter(Boolean).join(", ")}</p>
                )}
                {point?.[7] ? (
                  <img src={point[7]} alt="Место посадки" />
                ) : (
                  <small>
                    {s.preview && "Ориентиры условные · "}
                    {types[v]}
                  </small>
                )}
              </div>
              {point?.[3] && (
                <div>
                  <ParkingCircle />
                  <h3>{["Парковка", point[5]].filter(Boolean).join(" · ")}</h3>
                  <b>{point[3]}</b>
                  {point[4] && <p>{point[4]}</p>}
                  {point[6] && <p>{point[6]}</p>}
                  {point[8] ? (
                    <img src={point[8]} alt="Парковка" />
                  ) : (
                    point[5] && (
                      <div className="scheme">
                        Ⓟ · · · · {point[5]} · · · · <MapPin /> {types[v]}
                      </div>
                    )
                  )}
                </div>
              )}
            </section>
            {content.faq.length > 0 && (
              <>
                <h2>Вопросы и ответы</h2>
                <section className="card faq">
                  {content.faq.map((x) => (
                    <details key={x.id}>
                      <summary>{x.question}</summary>
                      <p>{x.answer}</p>
                    </details>
                  ))}
                </section>
              </>
            )}
            <footer>
              {contactList("footer")}
              {s.docs.map((x, i) => (
                <div key={i}>{docs(i)}</div>
              ))}
            </footer>
          </main>
        </>
      )}
      <dialog
        ref={dialog}
        className={modal === "admin" && s.role ? "office" : ""}
        onCancel={() => open("")}
      >
        <button className="close" aria-label="Закрыть" onClick={() => open("")}>
          <X />
        </button>
        {modal === "login" && (
          <form
            onSubmit={async (e) => {
              e.preventDefault();
              let x = await call("code");
              if (x) {
                C(false);
                K(x.code);
                open("code");
              } else if (!reg && terms === false) {
                J(true);
              }
            }}
          >
            <h2>{reg ? "Регистрация" : s.preview ? "Вход с тестовой почтой" : "Вход по почте"}</h2>
            {hint}
            {mail}
            {reg && agreements}
            {cap}
            {submit("Получить код", !captcha?.answer)}
            {
              <button
                type="button"
                onClick={() => {
                  J(!reg);
                  H("");
                }}
              >
                {reg ? "Уже есть аккаунт" : "Зарегистрироваться"}
              </button>
            }
          </form>
        )}
        {modal === "code" && (
          <form
            onSubmit={async (e) => {
              let b = form(e),
                booking = pending.current;
              if (!booking)
                return account("verify", b, service ? "admin" : "mine");
              if (!(await call("verify", b))) return;
              sessionStorage.removeItem("myTickets");
              A(false);
              P(false);
              // A failed booking leaves its message on the page.
              if (!(await book(booking))) M("");
            }}
          >
            <h2>Подтверждение почты</h2>
            <p>
              {email} ·{" "}
              {code ? (
                <>
                  Демо-код <b>{code}</b>
                </>
              ) : (
                "Код из письма"
              )}{" "}
              действует 5 минут.
            </p>
            {field("Одноразовый код", "code", "")}
            {submit(pending.current ? "Подтвердить и забронировать" : "Подтвердить")}
            <button
              type="button"
              onClick={() => {
                if (service) return open("");
                open("login");
              }}
            >
              Запросить заново
            </button>
          </form>
        )}
        {modal === "mine" && (
          <>
            <h2>Мои билеты</h2>
            <p>{s.email}</p>
            <div className="options">
              {["Предстоящие", "История"].map((l, i) => (
                <button
                  key={l}
                  aria-pressed={history === !!i}
                  onClick={() => Y(!!i)}
                >
                  {l}
                </button>
              ))}
            </div>
            {tripList(
              s.tickets.filter((t) => {
                let past =
                  !live(t) ||
                  t.used === t.n ||
                  Date.parse(t.d + "T" + t.time + ":00+03:00") < Date.now();
                return history === past;
              }),
            )}
            <button onClick={() => account("logout")}>
              <LogOut />
              Выйти
            </button>
          </>
        )}
        {modal === "ticket" && item && (
          <>
            <div className="pass">
              <b>
                {s.title || "Пролив"}
                {s.preview && " · ДЕМО · Не для проезда"}
              </b>
              {ticket(item)}
              <p>{s.points[item.r * types.length + item.v].slice(0, 2).join(" · ")}</p>
              {back[item.r] >= 0 && (
                <p>Прибытие — {s.points[back[item.r] * types.length + item.v][0]}</p>
              )}
              <p>
                {[item.source, item.email].filter(Boolean).join(" · ")}
              </p>
              {boardable && <QR value={item.token} />}
            </div>
            {boardable && (
              <>
                <details>
                  <summary>Код для ручной проверки</summary>
                  {item.token}
                </details>
                <button className="primary" onClick={save}>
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
              <button className="block" onClick={() => resend(item)}>
                Повторить отправку {!s.delivery && "· демо"}
              </button>
            )}
            {item.changeUntil && (
              <button className="block" onClick={() => startRebook(item)}>
                Перенести на другой рейс
              </button>
            )}
            {item.cancellable && (
              <button className="block" onClick={() => startCancel(item)}>Отменить бронь</button>
            )}
            {admin && live(item) && item.used > 0 && (
              <button
                onClick={async () => {
                  if (!confirm("Отменить посадку? Билет снова станет действующим."))
                    return;
                  let x = await call("unboard", { id: item.id });
                  if (x) {
                    I(x.item);
                    H("Посадка отменена");
                  }
                }}
              >
                Отменить посадку
              </button>
            )}
            {admin && live(item) && !item.used && (
              <>
                {item.email && (
                <button
                  onClick={() => {
                    R(item.r);
                    V(item.v);
                    D(item.d);
                    open("move");
                  }}
                >
                  Предложить перенос
                </button>
                )}
                <button onClick={() => startCancel(item)}>Аннулировать</button>
              </>
            )}
            <button
              onClick={() => open(s.role ? "admin" : s.email ? "mine" : signIn)}
            >
              {s.role ? "В панель" : "Мои билеты"}
            </button>
          </>
        )}
        {modal === "move" && (
          <>
            <h2>Перенос группы</h2>
            {selectors}
            {calendar}
            {ready &&
              s.rows
                .filter(
                  (x) => x.key !== item.key && !x.closed && x.limit >= item.n,
                )
                .map((x) => (
                  <button
                    key={x.key}
                    onClick={async () => {
                      if (
                        confirm("Предложить пассажиру рейс на " + x.time + "?")
                      ) {
                        let y = await call("offer", {
                          key: x.key,
                          n: item.n,
                          id: item.id,
                          req: uid(),
                        });
                        if (y) {
                          open("ticket");
                          H("Предложение доступно в кабинете пассажира");
                        }
                      }
                    }}
                  >
                    {x.time} · {x.free} мест
                  </button>
                ))}
            <p>Показаны только подходящие рейсы.</p>
          </>
        )}
        {modal === "cancel" && item && (
          <>
            <h2>{admin ? "Аннулировать билет?" : "Отменить бронь?"}</h2>
            {trip("Билет № " + item.id, item)}
            <ul>
              <li>
                Билет отменяется целиком. Пассажиров: {item.n}, места:{" "}
                {item.seats.join(", ")}.
              </li>
              <li>Места сразу станут доступны другим пассажирам.</li>
              <li>QR-код перестанет действовать. Вернуть билет нельзя.</li>
              {item.email && s.delivery && <li>Письмо об отмене придёт на почту.</li>}
            </ul>
            {item.cancellable && item.changeUntil && (
              <p>Отменить можно до {clock(item.changeUntil)} (МСК).</p>
            )}
            <button className="primary" disabled={busy} onClick={() => open(item.cancellable ? "mine" : "ticket")}>
              Оставить билет
            </button>
            {item.changeUntil && (
              <button className="block" disabled={busy} onClick={() => startRebook(item)}>
                Перенести на другой рейс
              </button>
            )}
            <button
              className="block danger"
              disabled={busy}
              onClick={async () => {
                if (!(await call("cancel", { id: item.id }))) return;
                open(admin ? "admin" : "mine");
                H("Билет № " + item.id + " отменён, места освобождены");
              }}
            >
              {busy ? "Подождите…" : admin ? "Аннулировать билет" : "Отменить бронь"}
            </button>
          </>
        )}
        {modal === "rebook" && item && (
          <>
            <h2>Перенос на другой рейс</h2>
            {trip("Сейчас · билет № " + item.id + " · пассажиров: " + item.n, item)}
            {transportPicker}
            {calendar}
            <div className="times">
              {!ready
                ? loading
                : s.rows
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
            {ready && !s.rows.some((x) => x.key !== item.key && x.free >= item.n) && (
              <p>
                Нет рейса, где хватает мест на всю группу. Выберите другую дату или
                транспорт.
              </p>
            )}
            {newTrip && (
              <>
                {trip("Станет", newTrip)}
                <p>
                  {staffMode ? "Пассажир получит" : "Вы получите"} новый билет с новым
                  QR-кодом, номера мест могут измениться. Прежний QR-код перестанет действовать.
                </p>
                {staffMode && <p>Согласуйте новый рейс с пассажиром до переноса.</p>}
              </>
            )}
            {item.changeUntil && (
              <p>Перенести можно до {clock(item.changeUntil)} (МСК).</p>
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
                show(x.item);
                H(
                  !x.item.email
                    ? "Билет перенесён. Почты у билета нет: покажите пассажиру новый QR-код или распечатайте билет."
                    : s.delivery
                      ? "Билет перенесён. Новый билет придёт на почту."
                      : "Билет перенесён.",
                );
              }}
            >
              {busy
                ? "Подождите…"
                : newTrip
                  ? "Перенести на " + fmt(newTrip.d) + ", " + newTrip.time
                  : "Выберите новое время"}
            </button>
            <button className="block" disabled={busy} onClick={() => open(service ? "admin" : "mine")}>
              Оставить прежний рейс
            </button>
          </>
        )}
        {modal === "control" && (
          <>
            <h2>Контроль посадки</h2>
            <button onClick={() => open("admin")}>Рабочая панель</button>
            <button className="primary" onClick={() => Z(!scan)}>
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
                    I(null);
                    setVerdict(null);
                    U(e.target.value.trim());
                  }}
                />
              </label>
              <button>Проверить билет</button>
            </form>
            {item && (
              <>
                {ticket(item)}
                <h3>Осталось мест — {item.n - item.used}</h3>
                {item.changeUntil && (
                  <button onClick={() => startRebook(item)}>
                    Перенести на другой рейс
                  </button>
                )}
                {item.used < item.n && (
                  <>
                    {counters(qty, Q, item.n - item.used)}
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
                          I(x.item);
                          Q(Math.max(1, x.item.n - x.item.used));
                          setVerdict({ ok: true, text: "Посадка подтверждена" });
                        } else {
                          I(null);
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
        {modal === "admin" &&
          (s.role ? (
            <Desk
              s={s}
              admin={admin}
              call={call}
              open={open}
              show={show}
              rebook={startRebook}
              field={field}
              notice={notice}
              H={H}
              busy={busy}
              logout={() => account("logout")}
              control={() => {
                I(null);
                U("");
                open("control");
              }}
            />
          ) : (
            <p>Сеанс завершён. Войдите снова.</p>
          ))}
        {notice && modal !== "admin" && !(modal === "control" && verdict) && (
          <div role="alert" className="warn">
            {notice}
          </div>
        )}
      </dialog>
    </>
  );
}



