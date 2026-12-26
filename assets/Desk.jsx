"use client";
import React, { useEffect, useState, useRef } from "react";
import {
  LayoutDashboard,
  CalendarDays,
  CalendarPlus,
  Ship,
  Files,
  SlidersHorizontal,
  Armchair,
  ClipboardCheck,
  Ticket,
  Users,
  Mail,
  Globe,
  ChartColumn,
  History,
  Settings,
  ScanLine,
  Waves,
  Plus,
  Download,
  RefreshCw,
  LogOut,
  Check,
  Menu,
} from "lucide-react";
import { date, types, routes, uid, live } from "./lib/trips.js";
import { QRCodeSVG } from "qrcode.react";
import SiteEditor from "./SiteEditor";
const names = [
  "Обзор",
  "Расписание",
  "Создание рейсов",
  "Транспортные средства",
  "Шаблоны расписания",
  "Лимиты",
  "Квоты и резерв",
  "Согласования",
  "Билеты и пассажиры",
  "Сотрудники",
  "Уведомления",
  "Управление сайтом",
  "Отчёты",
  "Журнал действий",
  "Системные настройки",
  "QR-контроль",
];
const icons = [
  LayoutDashboard,
  CalendarDays,
  CalendarPlus,
  Ship,
  Files,
  SlidersHorizontal,
  Armchair,
  ClipboardCheck,
  Ticket,
  Users,
  Mail,
  Globe,
  ChartColumn,
  History,
  Settings,
  ScanLine,
];
const fmt = (d) => d.slice(8) + "." + d.slice(5, 7) + "." + d.slice(0, 4);
const stamp = (t) =>
  new Date(t).toLocaleString("ru", {
    timeZone: "Europe/Moscow",
    dateStyle: "short",
    timeStyle: "short",
  });
const label = (k) => {
  if (!k) return "Все рейсы";
  let [d, r, v, t] = k.split("|");
  return [fmt(d), t, routes[r], types[v]].join(" · ");
};
const sum = (list, k) => list.reduce((a, x) => a + (x[k] || 0), 0);
const count = (n, one, few, many) =>
  n +
  " " +
  (n % 100 >= 11 && n % 100 <= 14
    ? many
    : n % 10 === 1
      ? one
      : [2, 3, 4].includes(n % 10)
        ? few
        : many);
const data = (e) => {
  e.preventDefault();
  return Object.fromEntries(new FormData(e.currentTarget));
};
function input(name, title, value = "", type = "number", req = true) {
  return (
    <label key={name}>
      {title}
      <input
        name={name}
        defaultValue={value}
        type={type}
        required={req}
        min={type === "number" ? 0 : undefined}
      />
    </label>
  );
}
function sel(name, title, values, val, onChange) {
  return (
    <label>
      {title}
      <select
        name={name}
        {...(onChange
          ? { value: val, onChange: (e) => onChange(e.target.value) }
          : { defaultValue: val })}
      >
        {values.map((x, i) => (
          <option key={i} value={x[0]}>
            {x[1]}
          </option>
        ))}
      </select>
    </label>
  );
}
const ranges = (arr) => [[-1, "Все"], ...arr.map((x, i) => [i, x])];
function Table({ heads, rows }) {
  return (
    <div className="scroll">
      <table>
        <thead>
          <tr>
            {heads.split("|").map((x) => (
              <th key={x}>{x}</th>
            ))}
          </tr>
        </thead>
        <tbody>
          {rows.map((row, i) => (
            <tr key={i}>
              {row.map((x, j) => (
                <td key={j}>{x}</td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
      {!rows.length && <p>По выбранным условиям записей нет.</p>}
    </div>
  );
}
async function excel() {
  return (await import("exceljs")).default;
}
async function download(title, values, ext) {
  let content;
  if (ext === "xlsx") {
    let E = await excel(),
      book = new E.Workbook(),
      sheet = book.addWorksheet(title.slice(0, 31));
    sheet.addRows(values);
    sheet.columns.forEach((c) => (c.width = 26));
    sheet.getRow(1).font = { bold: true };
    content = await book.xlsx.writeBuffer();
  } else
    content =
      "\uFEFF" +
      values
        .map((row) =>
          row
            .map(
              (x) =>
                '"' +
                String(x ?? "")
                  .replace(/^[=+@-]/, "'$&")
                  .replaceAll('"', '""') +
                '"',
            )
            .join(";"),
        )
        .join("\r\n");
  let a = document.createElement("a");
  a.href = URL.createObjectURL(new Blob([content]));
  a.download = title + "." + ext;
  a.click();
  setTimeout(() => URL.revokeObjectURL(a.href), 3000);
}
export default function Desk({
  s,
  admin,
  call,
  open,
  show,
  rebook,
  field,
  notice,
  H,
  busy,
  logout,
  control,
}) {
  const owner = admin && s.role === "Владелец";
  const [tab, T] = useState(0),
    [menu, M] = useState(false),
    [d, D] = useState(date(1)),
    [end, B] = useState(date(1)),
    [r, R] = useState(0),
    [v, V] = useState(0),
    [picked, P] = useState([]),
    [sample, S] = useState(null),
    [preview, Y] = useState([]),
    [file, F] = useState([]),
    [edit, E] = useState(null),
    [term, Q] = useState(""),
    [trip, K] = useState(""),
    [report, J] = useState("Бронирования"),
    [ready, O] = useState(false),
    [locationIndex, A] = useState(0),
    [tmpl, U] = useState(0),
    [look, setLook] = useState(""),
    [want, setWant] = useState(1);
  const filter = {
    d,
    end,
    r: Math.max(0, r),
    v: Math.max(0, v),
    allR: r < 0,
    allV: v < 0,
    desk: true,
    find: look,
  };
  const sync = async () => {
    if (await call("read", filter)) O(true);
  };
  useEffect(() => {
    O(false);
    P([]);
    K("");
    Y([]);
    F([]);
    sync();
  }, [d, end, r, v]);
  // The page has only parts of the emails, so the server looks for a whole address.
  useEffect(() => {
    let timer = setTimeout(
      () => setLook(/^\S+@\S+\.\S+$/.test(term.trim()) ? term.trim() : ""),
      500,
    );
    return () => clearTimeout(timer);
  }, [term]);
  useEffect(() => {
    if (ready) sync();
  }, [look]);
  useEffect(() => {
    let timer = setInterval(() => {
      if (!busy && document.visibilityState === "visible") sync();
    }, 30000);
    return () => clearInterval(timer);
  }, [d, end, r, v, busy, look]);
  const go = (i) => {
    T(i);
    M(false);
    E(null);
    H("");
    Y([]);
    document.querySelector(".workspace")?.scrollTo(0, 0);
  };
  // A retry with the same form keeps the key, so a lost response does not create a second ticket or hold.
  const keys = useRef({});
  const once = async (a, form, x) => {
    const same = a + JSON.stringify(form),
      key = (keys.current[same] ??= uid()),
      y = await run(a, { ...x, request: key, req: key });
    if (y) delete keys.current[same];
    return y;
  };
  const run = async (a, x = {}, msg = "Изменения сохранены") => {
    let y = await call(a, { ...filter, request: uid(), ...x });
    if (y) H(msg);
    return y;
  };
  const desk = s.desk;
  if (!desk)
    return (
      <div className="loading">
        {notice || "Загружаем рабочее место…"}
        <button onClick={sync}>Обновить</button>
      </div>
    );
  const {
    list,
    fleet,
    holds,
    events,
    records,
    templates,
    staff,
    queue,
    rights,
  } = desk;
  const can = (i) =>
    [0, 1, 6, 8, 15].includes(i) ||
    ([12, ...(admin ? [13] : [])].includes(i) && rights.includes("reports")) ||
    (admin &&
      ([2, 3, 4, 5, 7].includes(i)
        ? rights.includes("ops")
        : i === 9
          ? rights.includes("people")
          : [10, 11, 14].includes(i)
            ? rights.includes("config")
            : false));
  const flights = list.filter(
      (x) => x.status !== "Отменён" && x.status !== "Черновик",
    ),
    active = records.filter(live),
    pending = holds.filter((x) => x.status === "На согласовании"),
    used = sum(flights, "used"),
    held = sum(flights, "held"),
    capacity = sum(flights, "cap"),
    onSale = flights.reduce((a, x) => a + Math.max(0, x.limit), 0),
    nearest = flights.find((x) => x.free > 0),
    current = flights.find((x) => x.key === trip) || flights[0],
    choices = flights.map((x) => [
      x.key,
      label(x.key) + " · " + x.free + " своб.",
    ]),
    point = s.points[locationIndex];
  const tripSelect = sel("key", "Рейс", choices, current?.key || "", K);
  const mine = holds.filter((x) => x.key === current?.key && x.actor === s.email),
    own = mine.filter((x) => x.status === "Активен"),
    quotaLeft = Math.max(
      0,
      (current?.quota || 0) - sum(mine, "spent") - sum(own, "n"),
    ),
    needsApproval = want > quotaLeft;
  const state = (x) =>
    x.paused
      ? "Приостановлен"
      : x.closed
        ? x.status
        : !x.free
          ? "Нет мест"
          : x.status === "Опубликован"
            ? "Бронирование открыто"
            : x.status;
  const buttons = (text) => (
    <button className="cta" disabled={busy}>
      {text}
    </button>
  );
  const allKeys = list.filter((x) => x.status !== "Отменён").map((x) => x.key);
  const stats = [
    ["Вместимость", capacity],
    ["Брони", active.length],
    ["Занято мест", used],
    ["В резерве", held],
    ["Посадка по QR", sum(active, "used")],
    ["Неявки", sum(records, "absent")],
    ["Отмены рейсов", list.filter((x) => x.status === "Отменён").length],
    ["Согласования", pending.length],
  ];
  const schedule = (data, select) => (
    <Table
      heads={
        (select ? "Выбор|" : "") +
        "Отправление|Маршрут и транспорт|Статус|Загрузка|Резерв|Свободно|Квота|Действия"
      }
      rows={data.map((x) => [
        ...(select
          ? [
              <input
                aria-label={label(x.key)}
                type="checkbox"
                disabled={x.status === "Отменён"}
                checked={picked.includes(x.key)}
                onChange={() =>
                  P(
                    picked.includes(x.key)
                      ? picked.filter((y) => y !== x.key)
                      : [...picked, x.key],
                  )
                }
              />,
            ]
          : []),
        <>
          <b>{x.time}</b>
          {fmt(x.d)}
        </>,
        <>
          {routes[x.r]}
          <small>
            {types[x.v]} · {x.name}
          </small>
        </>,
        <span className={"tag " + (!x.closed && x.free ? "green" : "")}>
          {state(x)}
        </span>,
        <>
          {x.used} из {Math.max(0, x.limit)}
          <progress value={x.used + x.held} max={Math.max(1, x.limit)} />
        </>,
        x.held,
        <b>{x.free}</b>,
        x.quota,
        x.status === "Отменён" || x.status === "Черновик" ? (
          "—"
        ) : (
          <>
            <button
              onClick={() => {
                K(x.key);
                go(8);
              }}
            >
              Билеты
            </button>
            <button
              onClick={() => {
                K(x.key);
                go(6);
              }}
            >
              Резерв
            </button>
          </>
        ),
      ])}
    />
  );
  const reportData = {
    Бронирования: records.map((t) => [
      t.id,
      label(t.key),
      t.n,
      t.status,
      t.email,
      t.source,
      stamp(t.at),
    ]),
    Посадка: events
      .filter((x) => x.kind !== "Неявка")
      .map((x) => [
        x.ticket,
        label(x.key),
        x.kind === "Посадка" ? x.n : -x.n,
        x.actor,
        stamp(x.at),
      ]),
    Неявки: events
      .filter((x) => x.kind === "Неявка")
      .map((x) => [x.ticket, label(x.key), x.n, x.actor, stamp(x.at)]),
    Квоты: holds.map((x) => [
      label(x.key),
      x.actor,
      x.initial,
      x.spent,
      x.status,
    ]),
    Загрузка: list.map((x) => [label(x.key), x.cap, x.used, x.held, x.free]),
    "Билеты сотрудников": records
      .filter((x) => x.issuer)
      .map((x) => [x.id, label(x.key), x.n, x.issuer, x.status]),
    ...(admin
      ? {
          Пользователи: Object.entries(desk.accounts).map(([e, t]) => [
            e,
            stamp(t),
          ]),
          "Изменения рейсов": s.log.filter((x) =>
            ["create", "batch", "delay", "vehicle"].includes(x[2]),
          ),
          Уведомления: queue.map((x) => [
            stamp(x.at),
            x.kind,
            x.to,
            x.state,
            x.tries,
          ]),
          Аудит: s.log,
        }
      : {}),
  };
  const heads = {
    Бронирования: "Билет|Рейс|Мест|Статус|Почта|Источник|Оформлен",
    Посадка: "Билет|Рейс|Мест|Сотрудник|Время",
    Неявки: "Билет|Рейс|Мест|Сотрудник|Время",
    Квоты: "Рейс|Сотрудник|Запрошено|Использовано|Статус",
    Загрузка: "Рейс|Ёмкость|Занято|Резерв|Свободно",
    "Билеты сотрудников": "Билет|Рейс|Мест|Сотрудник|Статус",
    Пользователи: "Почта|Подтверждена",
    Уведомления: "Время|Событие|Получатель|Статус|Попытки",
    "Изменения рейсов": "Время|Автор|Операция|Объект|Детали",
    Аудит: "Время|Автор|Операция|Объект|Детали",
  };
  // Cancelled tickets stay in the list, but their seats are free.
  const activeSeats = (list) => sum(list.filter(live), "n");
  const totals = {
    Бронирования: [activeSeats(records), "мест в действующих билетах"],
    Посадка: [reportData.Посадка.reduce((a, x) => a + x[2], 0), "прошли посадку"],
    Неявки: [reportData.Неявки.reduce((a, x) => a + x[2], 0), "не явились"],
    Квоты: [sum(holds, "spent"), "мест выдано из резервов"],
    Загрузка: [used, "мест занято на рейсах, кроме отменённых"],
    "Билеты сотрудников": [
      activeSeats(records.filter((x) => x.issuer)),
      "мест в действующих билетах",
    ],
  };
  const total = totals[report];
  const reportFile = (title) =>
    ["Пользователи", "Изменения рейсов", "Уведомления", "Аудит"].includes(title)
      ? title
      : title + " " + fmt(d) + (end === d ? "" : "–" + fmt(end));
  const routeSel = sel("r", "Направление", ranges(routes), r, (x) => R(+x)),
    typeSel = sel("v", "Транспорт", ranges(types), v, (x) => V(+x));
  const available = fleet.filter(
    (x) =>
      !x.paused && (r === -1 || x.dirs.includes(r)) && (v === -1 || x.v === v),
  );
  const bus = available.find((x) => x.id === sample?.bus) || available[0];
  const logs = [
    "Пользователи",
    "Изменения рейсов",
    "Уведомления",
    "Аудит",
  ].includes(report);
  return (
    <div className="console">
      <section className={"rail " + (menu ? "visible" : "")}>
        <div>
          <Waves />
          Пролив
        </div>
        {names.map((x, i) => {
          let Icon = icons[i];
          return (
            can(i) && (
              <button key={i} aria-pressed={tab === i} onClick={() => go(i)}>
                <Icon />
                {x}
                {i === 7 && pending.length > 0 && <em>{pending.length}</em>}
              </button>
            )
          );
        })}
        <button onClick={logout}>
          <LogOut />
          Выйти
        </button>
      </section>
      <div className="workspace">
        <div className="deskhead">
          <button className="hamb" onClick={() => M(!menu)}>
            <Menu />
          </button>
          <div>
            <small>
              {admin ? "Панель администратора" : "Рабочее место сотрудника"} ·{" "}
              {s.role}
              {s.preview && " · Демо"}
            </small>
            <h2>{names[tab]}</h2>
          </div>
          <button title="Обновить" onClick={sync}>
            <RefreshCw />
          </button>
          <button onClick={() => open("")}>К входу</button>
        </div>
        <section className="filters" hidden={tab === 15}>
          {routeSel}
          {typeSel}
          <label>
            С даты
            <input
              type="date"
              value={d}
              onChange={(e) => {
                if (e.target.value) {
                  D(e.target.value);
                  B(e.target.value);
                }
              }}
            />
          </label>
          <label>
            По дату
            <input
              type="date"
              min={d}
              value={end}
              onChange={(e) => {
                if (e.target.value >= d) B(e.target.value);
              }}
            />
          </label>
        </section>
        {notice && (
          <div className="response" role="status">
            {notice}
          </div>
        )}
        {!ready ? (
          <p>Выберите период не более 32 дней</p>
        ) : (
          <div key={tab} className="area">
            {tab === 0 && (
              <>
                <section className="summary">
                  <div>
                    <small>Занято от мест в продаже</small>
                    <strong>
                      {onSale ? Math.round((100 * used) / onSale) : 0}%
                    </strong>
                    <progress value={used} max={onSale || 1} />
                  </div>
                  <div>
                    <small>Ближайший рейс со свободными местами</small>
                    <strong>
                      {count(nearest?.free || 0, "место", "места", "мест")}
                    </strong>
                    {nearest ? label(nearest.key) : "Свободных мест нет"}
                  </div>
                  {admin && (
                    <div>
                      <small>За сутки · все маршруты · {fmt(d)}</small>
                      <strong>
                        {list.find((x) => x.d === d)?.day || 0} / {s.day}
                      </strong>
                      Включая резерв
                    </div>
                  )}
                </section>
                <section className="figures">
                  {stats.map(([l, x]) => (
                    <div key={l}>
                      <small>{l}</small>
                      <b>{x}</b>
                    </div>
                  ))}
                </section>
                <section className="panel">
                  <div className="bar">
                    <h3>Отправления</h3>
                    <button onClick={() => go(1)}>Все рейсы</button>
                    {can(2) && (
                      <button className="cta" onClick={() => go(2)}>
                        <Plus />
                        Создать рейс
                      </button>
                    )}
                  </div>
                  {schedule(list.slice(0, 8), false)}
                </section>
              </>
            )}
            {tab === 1 && (
              <section className="panel">
                <div className="bar">
                  <h3>Расписание · {list.length}</h3>
                  {can(2) && (
                    <>
                      <button onClick={() => P(picked.length ? [] : allKeys)}>
                        {picked.length ? "Снять выбор" : "Выбрать все"}
                      </button>
                      <button className="cta" onClick={() => go(2)}>
                        <Plus />
                        Создать рейс
                      </button>
                    </>
                  )}
                </div>
                {can(2) && picked.length > 0 && (
                  <>
                    <form
                      className="fields"
                      onSubmit={async (e) => {
                        let x = data(e),
                          patch = {};
                        for (let k in x)
                          if (x[k] !== "")
                            patch[k] = k === "status" ? x[k] : +x[k];
                        if (!Object.keys(patch).length)
                          return H("Укажите параметры");
                        if (
                          patch.status === "Отменён" &&
                          !confirm(
                            "Аннулировать билеты и резервы выбранных рейсов?",
                          )
                        )
                          return;
                        if (await run("batch", { keys: picked, patch })) P([]);
                      }}
                    >
                      {sel(
                        "status",
                        "Статус",
                        [
                          "",
                          "Опубликован",
                          "Бронирование открыто",
                          "Посадка",
                          "Отправлен",
                          "Завершён",
                          "Отменён",
                        ].map((x) => [x, x || "Без изменений"]),
                      )}
                      {input("limit", "Лимит", "", "number", false)}
                      {input("quota", "Квота", "", "number", false)}
                      {input("close", "Закрытие, мин", "", "number", false)}
                      {input(
                        "release",
                        "Освобождение, мин",
                        "",
                        "number",
                        false,
                      )}
                      {buttons("Применить · " + picked.length)}
                    </form>
                    {picked.length === 1 && (
                      <form
                        className="fields"
                        onSubmit={async (e) => {
                          let x = data(e);
                          if (
                            await run("delay", {
                              key: picked[0],
                              target: x.day + picked[0].slice(10, 15) + x.time,
                            })
                          )
                            P([]);
                        }}
                      >
                        {input(
                          "day",
                          "Новая дата",
                          picked[0].slice(0, 10),
                          "date",
                        )}
                        {input(
                          "time",
                          "Новое время",
                          picked[0].slice(-5),
                          "time",
                        )}
                        {buttons("Перенести рейс")}
                      </form>
                    )}
                  </>
                )}
                {d === end
                  ? schedule(list, can(2))
                  : [...new Set(list.map((x) => x.d))]
                      .map((day) => [day, list.filter((x) => x.d === day)])
                      .map(
                      ([day, trips], i) => (
                        <details key={day} open={i === 0} className="day">
                          <summary>
                            <b>{fmt(day)}</b> ·{" "}
                            {count(trips.length, "рейс", "рейса", "рейсов")} ·
                            свободно {sum(trips, "free")}
                          </summary>
                          {schedule(trips, can(2))}
                        </details>
                      ),
                    )}
              </section>
            )}

            {tab === 2 && (
              <section className="panel">
                <h3>Серия отправлений</h3>
                <p>
                  Используется выбранный период. Укажите одно направление и вид
                  транспорта. Время московское.
                </p>
                {r >= 0 && v >= 0 && bus && (
                  <form
                    key={bus.id + tmpl}
                    onChange={() => Y([])}
                    onSubmit={async (e) => {
                      let x = data(e),
                        values = {
                          ...x,
                          days: new FormData(e.target).getAll("days"),
                        },
                        items = [];
                      if (e.nativeEvent.submitter.value === "template")
                        return run("template", {
                          name: x.name || bus.name,
                          values,
                        });
                      let add = (day, time) =>
                        items.push({
                          key: [day, r, v, time].join("|"),
                          bus: x.bus,
                          cap: +x.cap,
                          limit: +x.limit,
                          quota: +x.quota,
                          close: +x.close,
                          release: +x.release,
                        });
                      if (file.length)
                        file.forEach(([day, time]) => add(day, time));
                      else
                        for (
                          let i = Date.parse(d);
                          i <= Date.parse(end);
                          i += 86400000
                        )
                          if (
                            values.days.includes("" + new Date(i).getUTCDay())
                          )
                            x.times
                              .trim()
                              .split(/[,;\s]+/)
                              .forEach((time) =>
                                add(
                                  new Date(i).toISOString().slice(0, 10),
                                  time,
                                ),
                              );
                      if (
                        await run(
                          "preview",
                          { items },
                          "Пересечений нет. Проверьте отправления.",
                        )
                      )
                        Y(items);
                    }}
                  >
                    <div className="fields">
                      {sel(
                        "bus",
                        "Транспортное средство",
                        available.map((x) => [x.id, x.name]),
                        bus.id,
                        (id) => S({ bus: id }),
                      )}
                      {input(
                        "times",
                        "Отправления через пробел",
                        sample?.times || "15:00 16:00",
                        "text",
                      )}
                      {input("cap", "Вместимость", sample?.cap ?? bus.cap)}
                      {input("limit", "Лимит рейса", sample?.limit ?? bus.cap)}
                      {input("quota", "Квота", sample?.quota ?? desk.quota)}
                      {input(
                        "close",
                        "Закрыть за минут",
                        sample?.close ?? s.close,
                      )}
                      {input(
                        "release",
                        "Снять резерв за минут",
                        sample?.release ?? desk.release,
                      )}
                    </div>
                    <div className="bar">
                      {["Пн", "Вт", "Ср", "Чт", "Пт", "Сб", "Вс"].map(
                        (l, i) => (
                          <label key={l}>
                            <input
                              type="checkbox"
                              name="days"
                              value={(i + 1) % 7}
                              defaultChecked={
                                !sample?.days ||
                                sample.days.includes("" + ((i + 1) % 7))
                              }
                            />
                            {l}
                          </label>
                        ),
                      )}
                    </div>
                    <label>
                      Импорт CSV / XLSX · два столбца без заголовков, текст
                      ГГГГ-ММ-ДД и ЧЧ:ММ
                      <input
                        type="file"
                        accept=".xlsx,.csv"
                        onChange={async (e) => {
                          let f = e.target.files[0];
                          F([]);
                          if (!f) return;
                          try {
                            if (f.size > 1000000) throw Error();
                            let a;
                            if (f.name.toLowerCase().endsWith(".xlsx")) {
                              let E = await excel(),
                                book = new E.Workbook();
                              await book.xlsx.load(await f.arrayBuffer());
                              a = book.worksheets[0]
                                .getSheetValues()
                                .slice(1)
                                .map((row) =>
                                  row
                                    .slice(1)
                                    .map((z) =>
                                      z instanceof Date
                                        ? z
                                            .toISOString()
                                            .slice(
                                              z.getUTCFullYear() < 1901
                                                ? 11
                                                : 0,
                                              z.getUTCFullYear() < 1901
                                                ? 16
                                                : 10,
                                            )
                                        : String(z),
                                    ),
                                );
                            } else
                              a = (await f.text())
                                .trim()
                                .split(/\r?\n/)
                                .map((x) => x.split(/[;,]/));
                            if (
                              !a.length ||
                              a.length > 200 ||
                              a.some((x) => x.length !== 2)
                            )
                              throw Error();
                            F(a);
                            H("Строк для импорта · " + a.length);
                          } catch {
                            H("Проверьте формат файла. До 200 строк и 1 МБ.");
                          }
                        }}
                      />
                    </label>
                    <div className="bar">
                      {input(
                        "name",
                        "Название шаблона",
                        sample?.name || "",
                        "text",
                        false,
                      )}
                      <button value="template">Сохранить шаблон</button>
                      {buttons("Предпросмотр")}
                    </div>
                  </form>
                )}
                {!!preview.length && (
                  <>
                    <Table
                      heads="Рейс|Вместимость|Лимит|Квота"
                      rows={preview.map((x) => [
                        label(x.key),
                        x.cap,
                        x.limit,
                        x.quota,
                      ])}
                    />
                    <div className="bar">
                      {[false, true].map((publish) => (
                        <button
                          key={String(publish)}
                          className={publish ? "cta" : ""}
                          onClick={async () => {
                            if (
                              await run("create", { items: preview, publish })
                            ) {
                              D(preview[0].key.slice(0, 10));
                              B(preview.at(-1).key.slice(0, 10));
                              go(1);
                            }
                          }}
                        >
                          {publish ? "Опубликовать" : "В черновики"}
                        </button>
                      ))}
                    </div>
                  </>
                )}
              </section>
            )}
            {tab === 3 && (
              <>
                <section className="panel">
                  <h3>Парк транспорта</h3>
                  <Table
                    heads="Название|Вид|Мест|Лимит в день|Статус|Действие"
                    rows={fleet.map((x) => [
                      x.name,
                      types[x.v],
                      x.cap,
                      x.limit,
                      x.paused ? "Приостановлен" : "В работе",
                      <button onClick={() => E(x)}>Изменить</button>,
                    ])}
                  />
                </section>
                <section className="panel">
                  <h3>
                    {edit
                      ? "Редактирование · " + edit.id
                      : "Новое транспортное средство"}
                  </h3>
                  <form
                    key={edit?.id}
                    onSubmit={async (e) => {
                      let dirs = new FormData(e.target)
                          .getAll("dirs")
                          .map(Number),
                        x = data(e);
                      if (
                        await run("vehicle", {
                          vehicle: {
                            id: edit?.id,
                            name: x.name,
                            v: +x.v,
                            dirs,
                            cap: +x.cap,
                            limit: +x.limit,
                            duration: +x.duration,
                            prep: +x.prep,
                            paused: !!x.pause,
                          },
                        })
                      )
                        E(null);
                    }}
                  >
                    <div className="fields">
                      {input("name", "Название", edit?.name, "text")}
                      {sel(
                        "v",
                        "Вид",
                        types.map((x, i) => [i, x]),
                        edit?.v,
                      )}
                      {input("cap", "Вместимость", edit?.cap || 40)}
                      {input("limit", "Суточный лимит", edit?.limit ?? 200)}
                      {input("duration", "В пути, мин", edit?.duration || 40)}
                      {input("prep", "Подготовка, мин", edit?.prep ?? 15)}
                    </div>
                    <div className="bar">
                      {routes.map((x, i) => (
                        <label key={x}>
                          <input
                            type="checkbox"
                            name="dirs"
                            value={i}
                            defaultChecked={!edit || edit.dirs.includes(i)}
                          />
                          {x}
                        </label>
                      ))}
                      <label>
                        <input
                          type="checkbox"
                          name="pause"
                          defaultChecked={edit?.paused}
                        />
                        Приостановить
                      </label>
                      {buttons("Сохранить")}
                      {edit && (
                        <button type="button" onClick={() => E(null)}>
                          Новый
                        </button>
                      )}
                    </div>
                  </form>
                </section>
              </>
            )}
            {tab === 4 && (
              <section className="panel">
                <h3>Шаблоны отправлений</h3>
                <p>Шаблон можно сохранить при создании серии рейсов.</p>
                {templates.map((x) => (
                  <div className="bar" key={x.id}>
                    <b>
                      {x.name} · {x.values.times}
                    </b>
                    <button
                      onClick={() => {
                        let y = fleet.find((z) => z.id === x.values.bus);
                        R(y.dirs[0]);
                        V(y.v);
                        S(x.values);
                        U(tmpl + 1);
                        go(2);
                      }}
                    >
                      Использовать
                    </button>
                    <button
                      onClick={() =>
                        run("template", {
                          name: x.name + " · копия",
                          values: x.values,
                        })
                      }
                    >
                      Копировать
                    </button>
                  </div>
                ))}
              </section>
            )}
            {tab === 5 && (
              <>
                <section className="panel">
                  <h3>Общие ограничения</h3>
                  <form
                    onSubmit={(e) => {
                      let x = data(e);
                      for (let k in x) x[k] = +x[k];
                      run("limits", {
                        ...x,
                        dir: routes.map((_, i) => x["r" + i]),
                        limits: types.map((_, i) => x["v" + i]),
                      });
                    }}
                  >
                    <div className="fields">
                      {input("day", "Всего в сутки", s.day)}
                      {routes.map((x, i) => input("r" + i, x, s.dir[i]))}
                      {types.map((x, i) => input("v" + i, x, desk.limits[i]))}
                      {input("max", "Группа, чел.", s.max)}
                      {input("trip", "Билетов на почту на рейс", s.trip)}
                      {input("user", "Билетов на почту в день", s.user)}
                      {input("quota", "Служебная квота", desk.quota)}
                      {input("open", "Открытие за дней", s.open)}
                      {input("close", "Закрытие за минут", s.close)}
                      {input("release", "Снять резерв за минут", desk.release)}
                    </div>
                    {buttons("Сохранить лимиты")}
                  </form>
                </section>
                <section className="panel">
                  <h3>Дополнительный предел по фильтрам</h3>
                  <form
                    className="bar"
                    onSubmit={(e) => run("rule", { limit: +data(e).limit })}
                  >
                    {input("limit", "Мест в сутки")}
                    {buttons("Добавить на период")}
                  </form>
                  {desk.rules.map((x) => (
                    <div className="bar" key={x.id}>
                      {fmt(x.from)} — {fmt(x.to)} ·{" "}
                      {routes[x.r] || "Все маршруты"} ·{" "}
                      {types[x.v] || "Все виды"} · {x.limit}
                      <button onClick={() => run("rule", { id: x.id })}>
                        Снять
                      </button>
                    </div>
                  ))}
                </section>
              </>
            )}
            {tab === 6 && (
              <section className="panel">
                <h3>Служебный резерв</h3>
                {current && (
                  <form
                    onSubmit={async (e) => {
                      let x = data(e),
                        y = await once("reserve", x, {
                          key: x.key,
                          n: +x.n,
                          reason: x.reason,
                          // "0" means up to the common release before departure, which the server applies.
                          until: +x.hours
                            ? Date.now() + 3600000 * x.hours
                            : Date.parse(
                                x.key.slice(0, 10) +
                                  "T" +
                                  x.key.slice(-5) +
                                  ":00+03:00",
                              ),
                        }),
                        hold = y?.desk.holds.find(
                          (h) => h.key === x.key && h.actor === s.email,
                        );
                      if (y)
                        H(
                          hold?.status === "На согласовании"
                            ? "Запрос отправлен администратору. Места пока не держим."
                            : "Резерв оформлен. Места закреплены за вами.",
                        );
                    }}
                  >
                    {tripSelect}
                    <small>
                      Осталось {quotaLeft} из {current.quota} по квоте на этот
                      рейс · резерв снимается за {current.release} мин до
                      отправления.
                    </small>
                    <div className="fields">
                      <label>
                        Мест
                        <input
                          name="n"
                          type="number"
                          min={1}
                          max={Math.max(1, current.free)}
                          required
                          value={want}
                          onChange={(e) => setWant(+e.target.value)}
                        />
                      </label>
                      {sel("hours", "Срок", [
                        [1, "1 час"],
                        [3, "3 часа"],
                        [0, "До снятия перед рейсом"],
                      ])}
                      {input(
                        "reason",
                        needsApproval ? "Причина, обязательно" : "Причина",
                        "",
                        "text",
                        needsApproval,
                      )}
                    </div>
                    {needsApproval && (
                      <p>
                        Мест больше, чем осталось по квоте. Запрос рассмотрит
                        администратор, до его решения места не держим.
                      </p>
                    )}
                    {buttons(
                      needsApproval
                        ? "Отправить на согласование"
                        : "Запросить резерв",
                    )}
                  </form>
                )}
              </section>
            )}
            {[6, 7].includes(tab) && (
              <section className="panel">
                <h3>История и остатки</h3>
                <Table
                  heads="Рейс|Сотрудник|Статус|До|Запрос / выдано / резерв|Действия"
                  rows={holds.map((h) => [
                    label(h.key),
                    <>
                      {h.actor}
                      <small>{h.reason}</small>
                    </>,
                    h.status,
                    stamp(h.expires),
                    [h.initial, h.spent, h.status === "Активен" ? h.n : 0].join(
                      " / ",
                    ),
                    h.status === "На согласовании" && can(7) ? (
                      <>
                        <button
                          onClick={() =>
                            run("approve", { id: h.id, yes: true })
                          }
                        >
                          Согласовать
                        </button>
                        <button
                          onClick={() =>
                            run("approve", { id: h.id, yes: false })
                          }
                        >
                          Отклонить
                        </button>
                      </>
                    ) : h.status === "На согласовании" && h.actor === s.email ? (
                      <button
                        onClick={() =>
                          run("releaseHold", { id: h.id }, "Запрос отозван")
                        }
                      >
                        Отозвать
                      </button>
                    ) : h.status === "Активен" ? (
                      <button onClick={() => run("releaseHold", { id: h.id })}>
                        Освободить
                      </button>
                    ) : (
                      "—"
                    ),
                  ])}
                />
              </section>
            )}
            {tab === 8 && (
              <>
                <section className="panel">
                  <h3>Оформление билета</h3>
                  {current && (
                    <form
                      onSubmit={async (e) => {
                        let x = data(e),
                          [day, dr, vt] = x.key.split("|");
                        let y = await once("issue", x, {
                          ...x,
                          d: day,
                          r: +dr,
                          v: +vt,
                          end: day,
                          n: +x.n,
                          consent: !!x.consent,
                        });
                        if (y) show(y.item);
                      }}
                    >
                      {tripSelect}
                      <div className="fields">
                        {input(
                          "email",
                          "Почта пассажира, если есть",
                          "",
                          "email",
                          false,
                        )}
                        {input("n", "Пассажиров", 1)}
                        {sel(
                          "source",
                          "Источник",
                          desk.sources
                            .filter((x) => x !== "Сайт")
                            .map((x) => [x, x]),
                          "Касса",
                        )}
                        {sel("hold", "Остаток", [
                          ["", "Общий"],
                          ...own.map((x) => [
                            x.id,
                            "Резерв · " + x.n + " до " + stamp(x.expires),
                          ]),
                        ])}
                      </div>
                      <label>
                        <input type="checkbox" name="consent" />
                        Пассажир согласен на обработку почты и получение письма
                      </label>
                      <small>
                        Без почты сохраните или распечатайте билет сразу после
                        оформления.
                      </small>
                      {buttons("Оформить билет")}
                    </form>
                  )}
                </section>
                <section className="panel">
                  <h3>Пассажиры</h3>
                  <input
                    placeholder="Номер билета или полный адрес почты"
                    value={term}
                    onChange={(e) => Q(e.target.value)}
                  />
                  <Table
                    heads="Билет|Поездка|Посадка|Статус|Действия"
                    rows={records
                      .filter(
                        (x) =>
                          desk.found?.includes(x.id) ||
                          (x.id + x.email)
                            .toLowerCase()
                            .includes(term.trim().toLowerCase()),
                      )
                      .map((x) => [
                        <>
                          {x.id}
                          <small>{x.email || "без почты"}</small>
                        </>,
                        label(x.key),
                        <>
                          {x.n > 0 && x.used + " / " + x.n}
                          {x.absent > 0 && <small>Не пришли: {x.absent}</small>}
                        </>,
                        x.status,
                        <>
                          {admin && (
                            <button
                              onClick={() =>
                                show(s.tickets.find((t) => t.id === x.id))
                              }
                            >
                              Открыть
                            </button>
                          )}
                          {x.changeUntil && (
                            <button onClick={() => rebook(x)}>Перенести</button>
                          )}
                          {live(x) && x.email && (
                            <button
                              onClick={() =>
                                run(
                                  "resend",
                                  { id: x.id, token: "" },
                                  "Письмо поставлено в очередь",
                                )
                              }
                            >
                              Отправить ещё раз
                            </button>
                          )}
                          {x.missable && (
                            <button
                              onClick={() =>
                                confirm("Освободить непогашенные места?") &&
                                run("absence", { id: x.id, used: x.used })
                              }
                            >
                              Неявка
                            </button>
                          )}
                        </>,
                      ])}
                  />
                </section>
              </>
            )}

            {tab === 9 && (
              <section className="panel">
                <h3>Доступ и назначения</h3>
                <Table
                  heads="Почта|Роль|Статус|Назначения"
                  rows={Object.values(staff).map((x) => [
                    x.email,
                    x.role || "Без доступа",
                    x.blocked ? "Заблокирован" : "Активен",
                    <button onClick={() => E(x)}>Изменить</button>,
                  ])}
                />
                <form
                  key={edit?.email}
                  onSubmit={async (e) => {
                    let rights = new FormData(e.target).getAll("rights"),
                      x = data(e);
                    if (
                      await run(
                        "staff",
                        {
                          member: {
                            ...x,
                            r: +x.r,
                            v: +x.v,
                            point: +x.point,
                            blocked: !!x.blocked,
                            rights,
                          },
                        },
                        "Назначения сохранены. Сеансы отозваны.",
                      )
                    )
                      E(null);
                  }}
                >
                  <div className="fields">
                    {input("email", "Почта", edit?.email, "email")}
                    <label>
                      {edit ? "Новый пароль" : "Пароль"}
                      <input
                        name="password"
                        type="password"
                        autoComplete="new-password"
                        minLength={10}
                        maxLength={128}
                        placeholder={
                          edit ? "Пусто: не менять" : "Не короче 10 символов"
                        }
                      />
                    </label>
                    {sel(
                      "role",
                      "Роль",
                      [
                        ["Сотрудник", "Сотрудник"],
                        ["", "Без доступа · пассажир"],
                        ...(owner ? [["Администратор", "Администратор"]] : []),
                      ],
                      edit?.role,
                    )}
                    {sel("r", "Направление", ranges(routes), edit?.r)}
                    {sel("v", "Вид", ranges(types), edit?.v)}
                    {sel(
                      "point",
                      "Точка",
                      ranges(s.points.map((x) => x[0])),
                      edit?.point,
                    )}
                    {sel(
                      "key",
                      "Рейс",
                      [
                        ["", "Все"],
                        ...choices,
                        ...(edit?.key && !choices.some((x) => x[0] === edit.key)
                          ? [[edit.key, label(edit.key)]]
                          : []),
                      ],
                      edit?.key,
                    )}
                  </div>
                  <div className="bar">
                    {Object.entries({
                      reports: "Отчёты",
                      ops: "Управление рейсами",
                      people: "Персонал",
                      config: "Сайт и почта",
                    }).map(([k, l]) => (
                      <label key={k}>
                        <input
                          type="checkbox"
                          name="rights"
                          value={k}
                          defaultChecked={
                            edit ? edit.rights.includes(k) : k === "reports"
                          }
                        />
                        {l}
                      </label>
                    ))}
                    <label>
                      <input
                        type="checkbox"
                        name="blocked"
                        defaultChecked={edit?.blocked}
                      />
                      Блокировка
                    </label>
                  </div>
                  <small>
                    Сотруднику можно разрешить отчёты. Остальные права
                    применяются к администраторам. При сохранении все сеансы
                    пользователя отзываются. Администратор после пароля вводит
                    код из письма.
                  </small>
                  {buttons("Сохранить и отозвать сеансы")}
                </form>
              </section>
            )}
            {tab === 10 && (
              <>
                <section className="panel">
                  <h3>Очередь писем</h3>
                  <p>
                    {s.delivery
                      ? "Письма передаются почтовому сервису"
                      : "Доставка выключена: почтовый сервис не подключён."}
                  </p>
                  <Table
                    heads={heads.Уведомления}
                    rows={reportData.Уведомления}
                  />
                </section>
                <section className="panel">
                  <h3>Темы уведомлений</h3>
                  <form
                    onSubmit={(e) => run("messages", { messages: data(e) })}
                  >
                    <div className="fields">
                      {Object.entries(desk.messages).map(([k, x]) =>
                        input(k, k, x, "text"),
                      )}
                    </div>
                    {buttons("Обновить шаблоны")}
                  </form>
                </section>
              </>
            )}
            {tab === 11 && (
              <>
                <section className="panel">
                  <h3>Посадка и парковка</h3>
                  {sel(
                    "point",
                    "Пункт отправления",
                    s.points.map((x, i) => [
                      i,
                      routes[Math.floor(i / types.length)] + " · " + types[i % types.length],
                    ]),
                    locationIndex,
                    (x) => A(+x),
                  )}
                  <form
                    key={locationIndex}
                    onSubmit={async (e) => {
                      let x = data(e);
                      await run("content", {
                        r: Math.floor(locationIndex / types.length),
                        v: locationIndex % types.length,
                        point: point.map((_, i) => x["p" + i]),
                      });
                      sync();
                    }}
                  >
                    <div className="fields">
                      {[
                        "Название",
                        "Адрес",
                        "Проезд и ориентиры",
                        "Парковка",
                        "Режим работы",
                        "Расстояние",
                        "Въезд и проход",
                        "Фото посадки",
                        "Фото парковки",
                      ].map((l, i) =>
                        input(
                          "p" + i,
                          l,
                          point[i],
                          i > 6 ? "url" : "text",
                          i < 7,
                        ),
                      )}
                    </div>
                    {buttons("Сохранить информацию")}
                  </form>
                </section>
                <SiteEditor site={desk.site} run={run} busy={busy} />
                <section className="panel">
                  <h3>Документы</h3>
                  {s.docs.map(([name, url, version], index) => (
                    <div key={index}>
                      <a href={url} download={name + ".pdf"}>
                        {name} · v{version}
                      </a>
                      <input
                        type="file"
                        accept="application/pdf"
                        onChange={async (e) => {
                          let file = e.target.files[0];
                          if (!file) return;
                          if (
                            file.size > 240000 ||
                            (await file.slice(0, 4).text()) !== "%PDF"
                          )
                            return H("Нужен PDF до 240 КБ");
                          let reader = new FileReader();
                          reader.onload = () =>
                            run("doc", { name, index, url: reader.result });
                          reader.readAsDataURL(file);
                        }}
                      />
                    </div>
                  ))}
                </section>
                <section className="panel">
                  <h3>Билет и точки оформления</h3>
                  <form
                    onSubmit={(e) => {
                      let x = data(e);
                      run("settings", {
                        title: x.title,
                        sources: x.sources
                          .split(",")
                          .map((z) => z.trim())
                          .filter(Boolean),
                      });
                    }}
                  >
                    {input("title", "Заголовок билета", s.title, "text")}
                    {input(
                      "sources",
                      "Источники через запятую",
                      desk.sources.join(", "),
                      "text",
                    )}
                    {buttons("Сохранить")}
                  </form>
                  <div className="bar">
                    {[point[0], ...desk.sources.filter((x) => x !== "Сайт")].map((x) => (
                      <div key={x}>
                        <QRCodeSVG
                          value={
                            (s.passengerHost
                              ? "https://" + s.passengerHost
                              : location.origin) +
                            "/?point=" +
                            encodeURIComponent(x)
                          }
                          size={126}
                          level="M"
                          marginSize={4}
                        />
                        <b>{x}</b>
                      </div>
                    ))}
                  </div>
                </section>
              </>
            )}
            {tab === 12 && (
              <section className="panel">
                <div className="bar">
                  {sel(
                    "report",
                    "Отчёт",
                    Object.keys(reportData).map((x) => [x, x]),
                    report,
                    J,
                  )}
                  {["xlsx", "csv"].map((ext) => (
                    <button
                      key={ext}
                      onClick={async () => {
                        let x = await run(
                          "export",
                          { report: report + " " + ext },
                          "Выгрузка зарегистрирована",
                        );
                        if (x)
                          try {
                            await download(
                              reportFile(report),
                              [
                                heads[report].split("|"),
                                ...reportData[report],
                                ...(total
                                  ? [["Итого: " + total[1], "", total[0]]]
                                  : []),
                              ],
                              ext,
                            );
                          } catch {
                            H("Не удалось создать файл");
                          }
                      }}
                    >
                      <Download />
                      {ext.toUpperCase()}
                    </button>
                  ))}
                </div>
                <p>
                  {logs
                    ? "Общий журнал или справочник без фильтров."
                    : "Выбранный период · " +
                      count(
                        reportData[report].length,
                        "запись",
                        "записи",
                        "записей",
                      ) +
                      "."}{" "}
                  Посадка подтверждает использование билета, личность пассажира
                  не устанавливается.
                </p>
                {total && (
                  <p>
                    <b>
                      Итого: {total[0]} · {total[1]}
                    </b>
                  </p>
                )}
                <Table heads={heads[report]} rows={reportData[report]} />
              </section>
            )}
            {tab === 13 && (
              <section className="panel">
                <h3>Последние операции</h3>
                <Table
                  heads={heads.Аудит}
                  rows={s.log.map(([t, ...rest]) => [stamp(t), ...rest])}
                />
              </section>
            )}
            {tab === 14 && (
              <section className="panel">
                <h3>Параметры системы</h3>
                <p>Московское время · UTC+3</p>
                <p>
                  Места, лимиты и графический код проверяет сервер
                </p>
                <p>
                  Сеанс — 60 минут. Настройки бронирования собраны в разделе
                  «Лимиты».
                </p>
                <p>
                  Резервы истекают в указанное время. Рейсы базового расписания
                  планировщик создаёт каждую ночь.
                </p>
                <p>Почтовый сервис · {s.delivery ? "настроен" : "не подключён"}</p>
                <button onClick={() => go(5)}>Лимиты и сроки</button>
              </section>
            )}
            {tab === 15 && (
              <section className="panel">
                <p>
                  Для сканирования разрешите доступ к камере или введите код
                  билета вручную.
                </p>
                <button className="cta" onClick={control}>
                  <ScanLine />
                  Проверить билет
                </button>
              </section>
            )}
          </div>
        )}
      </div>
    </div>
  );
}
