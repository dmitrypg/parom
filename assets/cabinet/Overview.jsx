import React from "react";
import { Plus } from "lucide-react";
import { seats, shortDate } from "../lib/format.js";
import { live } from "../lib/trips.js";
import Panel from "../ui/Panel";
import Departures from "./Departures";
import { label, sum } from "./parts";

export default function Overview({ s, admin, can, d, go, onOpen, flights }) {
  const { list, holds, records } = s.desk,
    active = records.filter(live),
    used = sum(flights, "used"),
    onSale = flights.reduce((a, x) => a + Math.max(0, x.limit), 0),
    nearest = flights.find((x) => x.free > 0);
  const stats = [
    ["Вместимость", sum(flights, "cap")],
    ["Брони", active.length],
    ["Занято мест", used],
    ["В резерве", sum(flights, "held")],
    ["Посадка по QR", sum(active, "used")],
    ["Неявки", sum(records, "absent")],
    ["Отмены рейсов", list.filter((x) => x.status === "Отменён").length],
    [
      "Согласования",
      holds.filter((x) => x.status === "На согласовании").length,
    ],
  ];
  return (
    <>
      <section className="summary">
        <div>
          <small>Занято от мест в продаже</small>
          <strong>{onSale ? Math.round((100 * used) / onSale) : 0}%</strong>
          <progress value={used} max={onSale || 1} />
        </div>
        <div>
          <small>Ближайший рейс со свободными местами</small>
          <strong>{seats(nearest?.free || 0)}</strong>
          {nearest ? label(nearest.key) : "Свободных мест нет"}
        </div>
        {admin && (
          <div>
            <small>За сутки · все маршруты · {shortDate(d)}</small>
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
      <Panel>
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
        <Departures list={list.slice(0, 8)} onOpen={onOpen} />
      </Panel>
    </>
  );
}
