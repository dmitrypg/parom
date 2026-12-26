import { shortTime } from "../lib/format.js";
import { live } from "../lib/trips.js";
import { label, sum } from "./parts";

/** Reports about the whole site. The chosen period does not change them. */
export const logs = [
  "Пользователи",
  "Изменения рейсов",
  "Уведомления",
  "Аудит",
];
export const heads = {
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

/** Rows of each report and the totals under them. */
export function reports({ s, admin, flights }) {
  const { desk } = s,
    { list, holds, events, records, queue } = desk;
  const rows = {
    Бронирования: records.map((t) => [
      t.id,
      label(t.key),
      t.n,
      t.status,
      t.email,
      t.source,
      shortTime(t.at),
    ]),
    Посадка: events
      .filter((x) => x.kind !== "Неявка")
      .map((x) => [
        x.ticket,
        label(x.key),
        x.kind === "Посадка" ? x.n : -x.n,
        x.actor,
        shortTime(x.at),
      ]),
    Неявки: events
      .filter((x) => x.kind === "Неявка")
      .map((x) => [x.ticket, label(x.key), x.n, x.actor, shortTime(x.at)]),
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
            shortTime(t),
          ]),
          "Изменения рейсов": s.log.filter((x) =>
            ["create", "batch", "delay", "vehicle"].includes(x[2]),
          ),
          Уведомления: queue.map((x) => [
            shortTime(x.at),
            x.kind,
            x.to,
            x.state,
            x.tries,
          ]),
          Аудит: s.log,
        }
      : {}),
  };
  // Cancelled tickets stay in the list, but their seats are free.
  const activeSeats = (list) => sum(list.filter(live), "n");
  const totals = {
    Бронирования: [activeSeats(records), "мест в действующих билетах"],
    Посадка: [rows.Посадка.reduce((a, x) => a + x[2], 0), "прошли посадку"],
    Неявки: [rows.Неявки.reduce((a, x) => a + x[2], 0), "не явились"],
    Квоты: [sum(holds, "spent"), "мест выдано из резервов"],
    Загрузка: [sum(flights, "used"), "мест занято на рейсах, кроме отменённых"],
    "Билеты сотрудников": [
      activeSeats(records.filter((x) => x.issuer)),
      "мест в действующих билетах",
    ],
  };
  return { rows, totals };
}
