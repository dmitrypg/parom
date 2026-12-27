import React from "react";
import { shortDate } from "../lib/format.js";
import { routes, types } from "../lib/trips.js";
import { Table, label } from "./parts";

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

/** Table of departures. onOpen(tab, key) opens another section, with onPick the rows can be selected. */
export default function Departures({ list, onOpen, picked, onPick }) {
  return (
    <Table
      heads={
        (onPick ? "Выбор|" : "") +
        "Отправление|Маршрут и транспорт|Статус|Загрузка|Резерв|Свободно|Квота|Действия"
      }
      rows={list.map((x) => [
        ...(onPick
          ? [
              <input
                aria-label={label(x.key)}
                type="checkbox"
                disabled={x.status === "Отменён"}
                checked={picked.includes(x.key)}
                onChange={() =>
                  onPick(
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
          {shortDate(x.d)}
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
            <button onClick={() => onOpen(8, x.key)}>Билеты</button>
            <button onClick={() => onOpen(6, x.key)}>Резерв</button>
          </>
        ),
      ])}
    />
  );
}
