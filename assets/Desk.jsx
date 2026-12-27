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
  RefreshCw,
  LogOut,
  Menu,
} from "lucide-react";
import { date, types, routes, uid } from "./lib/trips.js";
import SiteEditor from "./SiteEditor";
import Panel from "./ui/Panel";
import QR from "./ui/QR";
import { excel } from "./cabinet/download.js";
import { HoldForm, HoldList } from "./cabinet/Holds";
import Overview from "./cabinet/Overview";
import { Table, data, input, label, ranges, sel } from "./cabinet/parts";
import Reports from "./cabinet/Reports";
import { heads, reports } from "./cabinet/reports.js";
import Schedule from "./cabinet/Schedule";
import Tickets from "./cabinet/Tickets";
import Submit from "./ui/Submit";
import { shortDate, shortTime } from "./lib/format.js";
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
export default function Desk({
  s,
  admin,
  call,
  open,
  show,
  rebook,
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
    [look, setLook] = useState("");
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
    templates,
    staff,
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
    pending = holds.filter((x) => x.status === "На согласовании"),
    current = flights.find((x) => x.key === trip) || flights[0],
    choices = flights.map((x) => [
      x.key,
      label(x.key) + " · " + x.free + " своб.",
    ]),
    point = s.points[locationIndex];
  const tripSelect = sel("key", "Рейс", choices, current?.key || "", K);
  const buttons = (text) => (
    <Submit className="cta" busy={busy}>
      {text}
    </Submit>
  );
  // Common props of the sections in assets/cabinet.
  const tools = {
    s,
    admin,
    can,
    run,
    once,
    go,
    H,
    show,
    rebook,
    buttons,
    d,
    end,
    flights,
    current,
    tripSelect,
    onOpen: (section, key) => {
      K(key);
      go(section);
    },
  };
  const routeSel = sel("r", "Направление", ranges(routes), r, (x) => R(+x)),
    typeSel = sel("v", "Транспорт", ranges(types), v, (x) => V(+x));
  const available = fleet.filter(
    (x) =>
      !x.paused && (r === -1 || x.dirs.includes(r)) && (v === -1 || x.v === v),
  );
  const bus = available.find((x) => x.id === sample?.bus) || available[0];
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
            {tab === 0 && <Overview {...tools} />}
            {tab === 1 && (
              <Schedule {...tools} picked={picked} onPick={P} />
            )}

            {tab === 2 && (
              <Panel title="Серия отправлений">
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
              </Panel>
            )}
            {tab === 3 && (
              <>
                <Panel title="Парк транспорта">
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
                </Panel>
                <Panel>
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
                </Panel>
              </>
            )}
            {tab === 4 && (
              <Panel title="Шаблоны отправлений">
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
              </Panel>
            )}
            {tab === 5 && (
              <>
                <Panel title="Общие ограничения">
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
                </Panel>
                <Panel title="Дополнительный предел по фильтрам">
                  <form
                    className="bar"
                    onSubmit={(e) => run("rule", { limit: +data(e).limit })}
                  >
                    {input("limit", "Мест в сутки")}
                    {buttons("Добавить на период")}
                  </form>
                  {desk.rules.map((x) => (
                    <div className="bar" key={x.id}>
                      {shortDate(x.from)} — {shortDate(x.to)} ·{" "}
                      {routes[x.r] || "Все маршруты"} ·{" "}
                      {types[x.v] || "Все виды"} · {x.limit}
                      <button onClick={() => run("rule", { id: x.id })}>
                        Снять
                      </button>
                    </div>
                  ))}
                </Panel>
              </>
            )}
            {tab === 6 && <HoldForm {...tools} />}
            {[6, 7].includes(tab) && <HoldList {...tools} />}
            {tab === 8 && <Tickets {...tools} term={term} onTerm={Q} />}

            {tab === 9 && (
              <Panel title="Доступ и назначения">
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
              </Panel>
            )}
            {tab === 10 && (
              <>
                <Panel title="Очередь писем">
                  <p>
                    {s.delivery
                      ? "Письма передаются почтовому сервису"
                      : "Доставка выключена: почтовый сервис не подключён."}
                  </p>
                  <Table
                    heads={heads.Уведомления}
                    rows={reports({ s, admin, flights }).rows.Уведомления}
                  />
                </Panel>
                <Panel title="Темы уведомлений">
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
                </Panel>
              </>
            )}
            {tab === 11 && (
              <>
                <Panel title="Посадка и парковка">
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
                </Panel>
                <SiteEditor site={desk.site} run={run} busy={busy} />
                <Panel title="Документы">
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
                </Panel>
                <Panel title="Билет и точки оформления">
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
                        <QR
                          value={
                            (s.passengerHost
                              ? "https://" + s.passengerHost
                              : location.origin) +
                            "/?point=" +
                            encodeURIComponent(x)
                          }
                          size={126}
                        />
                        <b>{x}</b>
                      </div>
                    ))}
                  </div>
                </Panel>
              </>
            )}
            {tab === 12 && (
              <Reports {...tools} report={report} onReport={J} />
            )}
            {tab === 13 && (
              <Panel title="Последние операции">
                <Table
                  heads={heads.Аудит}
                  rows={s.log.map(([t, ...rest]) => [shortTime(t), ...rest])}
                />
              </Panel>
            )}
            {tab === 14 && (
              <Panel title="Параметры системы">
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
              </Panel>
            )}
            {tab === 15 && (
              <Panel>
                <p>
                  Для сканирования разрешите доступ к камере или введите код
                  билета вручную.
                </p>
                <button className="cta" onClick={control}>
                  <ScanLine />
                  Проверить билет
                </button>
              </Panel>
            )}
          </div>
        )}
      </div>
    </div>
  );
}
