import React, { useEffect, useRef, useState } from "react";
import { X } from "lucide-react";
import "./desk.css";
import Entrance from "./cabinet/Entrance";
import Cancel from "./dialogs/Cancel";
import Code from "./dialogs/Code";
import Login from "./dialogs/Login";
import MyTickets from "./dialogs/MyTickets";
import Rebook, { rebooked } from "./dialogs/Rebook";
import TicketCard from "./dialogs/TicketCard";
import { pathOf, useAddress } from "./lib/address.js";
import { uid } from "./lib/trips.js";
import { useLogin } from "./lib/useLogin.js";
import { forgetTickets, useTrips } from "./lib/useTrips.js";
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
    staffMode = portal === "staff";
  const [modal, setModal] = useState(""),
    // Ticket shown in the open dialog.
    [item, setItem] = useState(null),
    // Pages of the staff. Passengers do not download them.
    [cabinet, setCabinet] = useState({}),
    [contactsOpen, setContactsOpen] = useState(false),
    [history, setHistory] = useState(false),
    // Mark of the place where the visitor scanned the QR code of the site.
    [source] = useState(
      () => new URLSearchParams(location.search).get("point") || "",
    );
  const dialog = useRef(),
    // Address of a ticket that waits for the login.
    wanted = useRef(""),
    // Key of the booking that the form prepares.
    bookingKey = useRef(""),
    // Booking that waits for the code from the letter.
    pending = useRef(null);
  const trips = useTrips({ portal, onOffline: () => open("mine") }),
    { s, trip, choose, offered, ready, busy, notice, setNotice, call } = trips,
    signedIn = !!(service ? s.role : s.email),
    admin = portal === "admin" && signedIn,
    login = useLogin({
      service,
      s,
      trip,
      api: trips.api,
      call,
      needed: modal === "login" || (!modal && ready && !signedIn),
      onError: setNotice,
    });

  function open(x) {
    if (modal === "admin" && x !== "admin") call("read");
    setModal(x);
    setNotice("");
    setContactsOpen(false);
    if (!x) {
      pending.current = null;
      wanted.current = "";
    }
    if (x === "login") login.reset();
  }
  useEffect(() => {
    // The file has another name after an update of the site, so an old page may not get it.
    if (service)
      import("./cabinet").then(setCabinet, () => setCabinet({ failed: true }));
  }, []);
  useEffect(() => {
    if (admin && new URLSearchParams(location.search).get("easyadmin") === "1")
      location.replace("/admin/easyadmin");
  }, [admin]);
  useEffect(() => {
    if (modal) {
      dialog.current.showModal();
      dialog.current.scrollTop = 0;
    } else dialog.current.close();
  }, [modal]);
  useAddress({
    active: ready && !service,
    path: pathOf(modal, item),
    onVisit: visit,
  });

  /** After a login or a logout: loads the new state and opens the next dialog. */
  async function changeSession(next = "") {
    forgetTickets();
    const x = await call();
    login.reset();
    if (service) login.setEmail("");
    setItem(null);
    if (next === "mine" && x) visit(wanted.current || "/tickets", x);
    else open(next);
  }
  async function logout() {
    if (await call("logout")) await changeSession();
  }
  async function requestCode() {
    const sent = await login.requestCode();
    if (sent) open("code");
    return sent;
  }
  async function enterPassword(values) {
    const next = await login.enterPassword(values);
    if (next === "code") return open("code");
    if (!next) return;
    await call();
    open("admin");
  }
  async function confirmCode(values) {
    const booking = pending.current;
    if (!(await login.verify(values))) return;
    if (!booking) return changeSession(service ? "admin" : "mine");
    forgetTickets();
    login.reset();
    // A failed booking leaves its message on the page.
    if (!(await book(booking))) setModal("");
  }
  async function book(booking) {
    const x = await call("book", { ...booking, source });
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
  function startRebook(t) {
    setItem(t);
    open("rebook");
    trips.load({ d: t.d, r: t.r, v: t.v });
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
  const challenge = <Challenge {...login.challenge} />;
  const mail = (
    <MailField
      value={login.email}
      onChange={login.setEmail}
      preview={s.preview}
    />
  );
  const agreements = <Agreements docs={s.docs} {...login.agreements} />;
  const route = (
    <RoutePicker value={trip.r} onChange={(r) => choose({ r })}>
      <TransportPicker
        offered={offered}
        value={trip.v}
        ready={ready}
        onChange={(v) => choose({ v })}
      />
    </RoutePicker>
  );
  const calendar = <DateField value={trip.d} onChange={(d) => choose({ d })} />;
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
          email={login.email}
          captcha={challenge}
          answered={login.answered}
          busy={busy}
          onLogin={enterPassword}
        />
      ) : (
        <Site
          s={s}
          hint={hint}
          point={trips.point}
          arrival={trips.arrival}
          type={trip.v}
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
              selection={[trip.d, trip.r, trip.v, login.email].join("|")}
              request={bookingKey}
              route={route}
              calendar={modal !== "rebook" && calendar}
              hasTransport={offered.length > 0}
              mail={mail}
              agreements={agreements}
              captcha={!modal && !s.email && challenge}
              answered={login.answered}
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
            accepted={login.agreements.terms}
            answered={login.answered}
            busy={busy}
            clearNotice={() => setNotice("")}
            onSubmit={requestCode}
          />
        )}
        {modal === "code" && (
          <Code
            email={login.email}
            demoCode={login.demoCode}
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
              choose({ d: item.d, r: item.r, v: item.v });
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
            type={trip.v}
            onType={(v) => choose({ v })}
            day={trip.d}
            onDay={(d) => choose({ d })}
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
