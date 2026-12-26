import React, { useEffect, useRef, useState } from "react";
import { X } from "lucide-react";
import "./desk.css";
import adminApi from "./api/admin";
import restApi from "./api/rest";
import Entrance from "./cabinet/Entrance";
import Cancel from "./dialogs/Cancel";
import Code from "./dialogs/Code";
import Login from "./dialogs/Login";
import MyTickets from "./dialogs/MyTickets";
import Rebook, { rebooked } from "./dialogs/Rebook";
import TicketCard from "./dialogs/TicketCard";
import { pathOf, useAddress } from "./lib/address.js";
import { back, date, initial, shown, types, uid } from "./lib/trips.js";
import Agreements from "./site/Agreements";
import Booking from "./site/Booking";
import MailField from "./site/MailField";
import Site from "./site/Site";
import Challenge from "./ui/Challenge";
import DateField from "./ui/DateField";
import RoutePicker from "./ui/RoutePicker";
import TransportPicker from "./ui/TransportPicker";

/** State and dialogs of the site "/", of the cabinet "/staff" and of the panel "/admin". */
export default function Portal({ portal = "passenger" }) {
  const service = portal !== "passenger",
    staffMode = portal === "staff",
    purpose = service ? "password" : "code",
    [api] = useState(() => (portal === "admin" ? adminApi : restApi(portal)));
  const [s, setS] = useState({ ...initial(), rows: [], email: "", role: "" }),
    // Day, direction and type of transport: every change loads the departures again.
    [d, setDay] = useState(""),
    [r, setRoute] = useState(0),
    [v, setType] = useState(0),
    [ready, setReady] = useState(false),
    [busy, setBusy] = useState(false),
    [notice, setNotice] = useState(""),
    [modal, setModal] = useState(""),
    // Pages of the staff. Passengers do not download them.
    [cabinet, setCabinet] = useState({}),
    // Ticket shown in the open dialog.
    [item, setItem] = useState(null),
    [email, setEmail] = useState(""),
    [terms, setTerms] = useState(false),
    [policy, setPolicy] = useState(false),
    [captcha, setCaptcha] = useState(null),
    [demoCode, setDemoCode] = useState(""),
    [source, setSource] = useState(""),
    [contactsOpen, setContactsOpen] = useState(false),
    [history, setHistory] = useState(false);
  const dialog = useRef(),
    lock = useRef(false),
    serial = useRef(0),
    challengeSerial = useRef(0),
    // Address of a ticket that waits for the login.
    wanted = useRef(""),
    // Key of the booking that the form prepares.
    bookingKey = useRef(""),
    // Booking that waits for the code from the letter.
    pending = useRef(null);
  const admin = portal === "admin" && !!s.role,
    point = s.points[r * types.length + v],
    arrival = back[r] >= 0 ? s.points[back[r] * types.length + v] : null,
    // The site shows a type of transport only in the directions where it has a boarding point.
    offered = types
      .map((_, i) => i)
      .filter(
        (i) =>
          service || (shown.includes(i) && s.points[r * types.length + i]?.[0]),
      );

  function open(x) {
    if (modal === "admin" && x !== "admin") call("read");
    setModal(x);
    setNotice("");
    setContactsOpen(false);
    if (!x) {
      pending.current = null;
      wanted.current = "";
    }
    if (x === "login") {
      setTerms(false);
      setPolicy(false);
      setCaptcha(null);
    }
  }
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
      const x = await api(a, {
        d,
        r,
        v,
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
        setS(x);
        if (x.testEmail && !service) setEmail(x.testEmail);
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
        setReady(true);
      }
      return x;
    } catch (e) {
      setNotice(e.message);
      if (!service && !navigator.onLine && a === "read") {
        const saved = JSON.parse(sessionStorage.getItem("myTickets") || "null");
        if (saved) {
          setS({
            ...s,
            ...saved,
            email: "Локальная копия • статус не проверен",
          });
          open("mine");
        }
      }
      if (["code", "password"].includes(a)) setCaptcha(null);
      if (write && (["book", "rebook", "cancel"].includes(a) || e.signedOut))
        await call("read");
    } finally {
      if (write) {
        lock.current = false;
        setBusy(false);
      }
    }
  }
  async function refreshCaptcha() {
    const i = ++challengeSerial.current;
    try {
      const x = await api("challenge", { d, r, v, purpose });
      if (i === challengeSerial.current)
        setCaptcha({ ...x.challenge, answer: "" });
    } catch (e) {
      setNotice(e.message);
    }
  }
  useEffect(() => {
    const query = new URLSearchParams(location.search);
    setDay(date(1));
    setSource(query.get("point") || "");
    // The file has another name after an update of the site, so an old page may not get it.
    if (service)
      import("./cabinet").then(setCabinet, () => setCabinet({ failed: true }));
  }, []);
  useEffect(() => {
    if (admin && new URLSearchParams(location.search).get("easyadmin") === "1")
      location.replace("/admin/easyadmin");
  }, [admin]);
  useEffect(() => {
    if (d) {
      setReady(false);
      call();
    }
  }, [d, r, v]);
  useEffect(() => {
    if (ready && offered.length && !offered.includes(v)) setType(offered[0]);
  }, [ready, r, s.points]);
  useEffect(() => {
    if (modal) {
      dialog.current.showModal();
      dialog.current.scrollTop = 0;
    } else dialog.current.close();
  }, [modal]);
  useEffect(() => {
    const signedIn = service ? s.role : s.email;
    if (d && !captcha && ((!modal && ready && !signedIn) || modal === "login"))
      refreshCaptcha();
  }, [!!d, !!captcha, modal, ready, s.email, s.role]);
  useAddress({
    active: ready && !service,
    path: pathOf(modal, item),
    onVisit: visit,
  });

  async function changeSession(a, extra = {}, next = "") {
    if (!(await call(a, extra))) return;
    sessionStorage.removeItem("myTickets");
    const x = await call();
    setTerms(false);
    setPolicy(false);
    setCaptcha(null);
    if (service) setEmail("");
    setItem(null);
    if (next === "mine" && x) visit(wanted.current || "/tickets", x);
    else open(next);
  }
  const logout = () => changeSession("logout");
  async function requestCode() {
    const x = await call("code");
    if (!x) return false;
    setCaptcha(null);
    setDemoCode(x.code);
    open("code");
    return true;
  }
  async function login(values) {
    const x = await call("password", values);
    if (!x) return;
    setCaptcha(null);
    if (x.next === "code") {
      setEmail(values.email);
      setDemoCode(x.code);
      return open("code");
    }
    await call();
    open("admin");
  }
  async function confirmCode(values) {
    const booking = pending.current;
    if (!booking)
      return changeSession("verify", values, service ? "admin" : "mine");
    if (!(await call("verify", values))) return;
    sessionStorage.removeItem("myTickets");
    setTerms(false);
    setPolicy(false);
    // A failed booking leaves its message on the page.
    if (!(await book(booking))) setModal("");
  }
  async function book(booking) {
    const x = await call("book", booking);
    if (!x) return false;
    bookingKey.current = uid();
    show(x.item);
    return true;
  }
  async function submitBooking(booking) {
    if (s.email) return book(booking);
    if (await requestCode()) pending.current = booking;
  }

  /** Opens the dialog of an address of the site. */
  function visit(path, { email, tickets } = s) {
    const [, section, id, action] = path.split("/");
    if (!section) return open("");
    if (!email) {
      open("login");
      wanted.current = section === "tickets" ? path : "";
      return;
    }
    const t = id && tickets.find((x) => x.id === id);
    if (!t) {
      open("mine");
      if (id) setNotice("Билет № " + id + " не найден в вашем кабинете.");
    } else if (action === "move" && t.changeUntil) startRebook(t);
    else if (action === "cancel" && t.cancellable) startCancel(t);
    else show(t);
  }
  function show(t) {
    setItem(t);
    open("ticket");
  }
  function choose(t) {
    setRoute(t.r);
    setType(t.v);
    setDay(t.d);
  }
  function startRebook(t) {
    setItem(t);
    choose(t);
    setReady(false);
    open("rebook");
    call("read", { d: t.d, r: t.r, v: t.v });
  }
  function startCancel(t) {
    setItem(t);
    open("cancel");
  }
  async function cancel() {
    if (!(await call("cancel", { id: item.id }))) return;
    open(admin ? "admin" : "mine");
    setNotice("Билет № " + item.id + " отменён, места освобождены");
  }
  async function resend() {
    if (await call("resend", { token: item.token, id: item.id }))
      setNotice(
        s.delivery
          ? "Копия добавлена в очередь"
          : "Демо • копия добавлена в очередь, отправка отключена",
      );
  }
  async function unboard() {
    const x = await call("unboard", { id: item.id });
    if (!x) return;
    setItem(x.item);
    setNotice("Посадка отменена");
  }

  const loading =
    notice && !busy ? (
      <button
        type="button"
        onClick={() => {
          setNotice("");
          call();
        }}
      >
        Повторить
      </button>
    ) : (
      "Загрузка рейсов…"
    );
  const challenge = (
    <Challenge
      captcha={captcha}
      onAnswer={(answer) => setCaptcha((x) => ({ ...x, answer }))}
      onRefresh={refreshCaptcha}
      onError={setNotice}
    />
  );
  const mail = (
    <MailField value={email} onChange={setEmail} preview={s.preview} />
  );
  const agreements = (
    <Agreements
      docs={s.docs}
      terms={terms}
      onTerms={setTerms}
      policy={policy}
      onPolicy={setPolicy}
    />
  );
  const route = (
    <RoutePicker value={r} onChange={setRoute}>
      <TransportPicker
        offered={offered}
        value={v}
        ready={ready}
        onChange={setType}
      />
    </RoutePicker>
  );
  const calendar = <DateField value={d} onChange={setDay} />;
  const hint = s.preview && (
    <div className="hint">
      Тестовая почта назначена этому браузеру. Используйте только вымышленные
      данные. {!s.delivery && "Письма не отправляются."}
    </div>
  );
  const pageNotice = modal ? "" : notice;
  return (
    <>
      {service ? (
        <Entrance
          staff={staffMode}
          ready={ready}
          role={s.role}
          notice={pageNotice}
          onOpen={() => open("admin")}
          onLogout={logout}
          email={email}
          captcha={challenge}
          answered={!!captcha?.answer}
          busy={busy}
          onLogin={login}
        />
      ) : (
        <Site
          s={s}
          hint={hint}
          point={point}
          arrival={arrival}
          type={v}
          header={{
            contactsOpen,
            onContacts: () => setContactsOpen(!contactsOpen),
            onTickets: () => {
              if (s.email) call();
              open(s.email ? "mine" : "login");
            },
            onAccount: () => open(s.email ? "mine" : "login"),
          }}
          booking={(note) => (
            <Booking
              s={s}
              ready={ready}
              loading={loading}
              busy={busy}
              notice={pageNotice}
              note={note}
              selection={[d, r, v, email].join("|")}
              request={bookingKey}
              route={route}
              calendar={modal !== "rebook" && calendar}
              hasTransport={offered.length > 0}
              mail={mail}
              agreements={agreements}
              captcha={!modal && !s.email && challenge}
              answered={!!captcha?.answer}
              onSubmit={submitBooking}
            />
          )}
        />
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
          <Login
            preview={s.preview}
            hint={hint}
            mail={mail}
            agreements={agreements}
            captcha={challenge}
            accepted={terms}
            answered={!!captcha?.answer}
            busy={busy}
            clearNotice={() => setNotice("")}
            onSubmit={requestCode}
          />
        )}
        {modal === "code" && (
          <Code
            email={email}
            demoCode={demoCode}
            booking={!!pending.current}
            busy={busy}
            onSubmit={confirmCode}
            onAgain={() => open(service ? "" : "login")}
          />
        )}
        {modal === "mine" && (
          <MyTickets
            email={s.email}
            tickets={s.tickets}
            history={history}
            onHistory={setHistory}
            call={call}
            busy={busy}
            onShow={show}
            onMoved={(t) => {
              show(t);
              call();
            }}
            onRebook={startRebook}
            onCancel={startCancel}
            onLogout={logout}
          />
        )}
        {modal === "ticket" && item && (
          <TicketCard
            item={item}
            title={s.title}
            preview={s.preview}
            points={s.points}
            delivery={s.delivery}
            service={service}
            admin={admin}
            onResend={resend}
            onRebook={() => startRebook(item)}
            onCancel={() => startCancel(item)}
            onUnboard={unboard}
            onOffer={() => {
              choose(item);
              open("move");
            }}
            onBack={() => open(service ? "admin" : s.email ? "mine" : "login")}
          />
        )}
        {modal === "cancel" && item && (
          <Cancel
            item={item}
            admin={admin}
            delivery={s.delivery}
            busy={busy}
            onKeep={() => open(item.cancellable ? "mine" : "ticket")}
            onRebook={() => startRebook(item)}
            onConfirm={cancel}
          />
        )}
        {modal === "rebook" && item && (
          <Rebook
            item={item}
            call={call}
            busy={busy}
            rows={s.rows}
            ready={ready}
            loading={loading}
            offered={offered}
            type={v}
            onType={setType}
            day={d}
            onDay={setDay}
            byStaff={staffMode}
            onDone={(t) => {
              show(t);
              setNotice(rebooked(t, s.delivery));
            }}
            onBack={() => open(service ? "admin" : "mine")}
          />
        )}
        {["move", "control", "admin"].includes(modal) && !cabinet.Desk && (
          <p>
            {cabinet.failed
              ? "Не удалось загрузить рабочее место. Обновите страницу."
              : "Загружаем рабочее место…"}
          </p>
        )}
        {modal === "move" && cabinet.Offer && (
          <cabinet.Offer
            item={item}
            rows={s.rows}
            ready={ready}
            call={call}
            onDone={() => {
              open("ticket");
              setNotice("Предложение доступно в кабинете пассажира");
            }}
          >
            {route}
            {calendar}
          </cabinet.Offer>
        )}
        {modal === "control" && cabinet.Control && (
          <cabinet.Control
            call={call}
            busy={busy}
            notice={notice}
            clearNotice={() => setNotice("")}
            canRebook={(t) => t.changeUntil}
            onRebook={startRebook}
            onBack={() => open("admin")}
          />
        )}
        {modal === "admin" &&
          cabinet.Desk &&
          (s.role ? (
            <cabinet.Desk
              s={s}
              admin={admin}
              call={call}
              open={open}
              show={show}
              rebook={startRebook}
              notice={notice}
              H={setNotice}
              busy={busy}
              logout={logout}
              control={() => open("control")}
            />
          ) : (
            <p>Сеанс завершён. Войдите снова.</p>
          ))}
        {notice && !["admin", "control"].includes(modal) && (
          <div role="alert" className="warn">
            {notice}
          </div>
        )}
      </dialog>
    </>
  );
}
