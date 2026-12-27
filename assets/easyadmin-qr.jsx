import React, { useEffect, useRef, useState } from "react";
import { createRoot } from "react-dom/client";
import { ScanLine, X } from "lucide-react";
import "./desk.css";
import "./easyadmin-qr.css";
import adminApi from "./api/admin";

const staffPanel = location.pathname.startsWith("/staff/easyadmin");

async function staffApi(a, params) {
  const response = await fetch("/staff/easyadmin/qr-api", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ ...params, a }),
    }),
    x = await response.json();
  if (x.error) throw Error(x.error);
  if (x.directions) setNetwork(x.directions, x.transports);
  return x;
}
import Control from "./dialogs/Control";
import Rebook, { rebooked } from "./dialogs/Rebook";
import { longDate } from "./lib/format.js";
import { date, routes, setNetwork, types } from "./lib/trips.js";
import Panel from "./ui/Panel";
import QR from "./ui/QR";

function App() {
  const dialog = useRef(),
    lock = useRef(false);
  const [busy, setBusy] = useState(false),
    [notice, setNotice] = useState(""),
    [ready, setReady] = useState(false),
    [rows, setRows] = useState([]),
    [d, setDay] = useState(date(1)),
    [r, setRoute] = useState(0),
    [v, setType] = useState(0),
    [modal, setModal] = useState(""),
    [item, setItem] = useState(null);

  async function call(a, extra = {}) {
    const write = a !== "read";
    if (write && lock.current) return;
    if (write) {
      setBusy(true);
      lock.current = true;
      setNotice("");
    }
    try {
      const x = await (staffPanel ? staffApi : adminApi)(a, {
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

  function load(trip) {
    setDay(trip.d);
    setRoute(trip.r);
    setType(trip.v);
    setReady(false);
    call("read", trip).then((x) => x && setReady(true));
  }

  function startRebook(t) {
    setItem(t);
    open("rebook");
    load({ d: t.d, r: t.r, v: t.v });
  }

  if (!ready && !modal) return <p>{notice || "Загружаем QR-контроль…"}</p>;

  return (
    <div className="workspace proliv-qr">
      <Panel>
        <p>
          Для сканирования разрешите доступ к камере или введите код билета
          вручную.
        </p>
        <button className="cta" onClick={() => open("control")}>
          <ScanLine />
          Проверить билет
        </button>
      </Panel>
      <dialog ref={dialog} onCancel={() => open("")}>
        <button className="close" aria-label="Закрыть" onClick={() => open("")}>
          <X />
        </button>
        {modal === "control" && (
          <Control
            call={call}
            busy={busy}
            notice={notice}
            clearNotice={() => setNotice("")}
            canRebook={(t) => t.status === "Действителен"}
            onRebook={startRebook}
            onBack={() => open("")}
          />
        )}
        {modal === "rebook" && item && (
          <Rebook
            item={item}
            call={call}
            busy={busy}
            rows={rows}
            ready={ready}
            loading="Загрузка рейсов…"
            offered={types.map((_, i) => i)}
            type={v}
            onType={(x) => load({ d, r, v: x })}
            day={d}
            onDay={(x) => load({ d: x, r, v })}
            byStaff
            onDone={(t) => {
              setItem(t);
              open("ticket");
              setNotice(rebooked(t, true));
            }}
            onBack={() => open("")}
          />
        )}
        {modal === "ticket" && item && (
          <div className="pass">
            <h2>{routes[item.r]}</h2>
            <p>
              {types[item.v]} · {longDate(item.d)} в {item.time}
            </p>
            <strong>
              {item.status} · № {item.id}
            </strong>
            {item.token && <QR value={item.token} />}
            <button className="block" onClick={() => open("")}>
              Рабочая панель
            </button>
          </div>
        )}
        {notice && modal !== "control" && (
          <div role="alert" className="warn">
            {notice}
          </div>
        )}
      </dialog>
    </div>
  );
}

createRoot(document.getElementById("qr-root")).render(<App />);
