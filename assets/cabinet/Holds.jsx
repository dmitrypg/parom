import React, { useState } from "react";
import { shortTime } from "../lib/format.js";
import Panel from "../ui/Panel";
import { Table, data, input, label, sel, sum } from "./parts";

/** Form that keeps seats for the employee. */
export function HoldForm({ s, once, H, buttons, current, tripSelect }) {
  const [want, setWant] = useState(1),
    { holds } = s.desk;
  const mine = holds.filter(
      (x) => x.key === current?.key && x.actor === s.email,
    ),
    quotaLeft = Math.max(
      0,
      (current?.quota || 0) -
        sum(mine, "spent") -
        sum(
          mine.filter((x) => x.status === "Активен"),
          "n",
        ),
    ),
    needsApproval = want > quotaLeft;
  return (
    <Panel title="Служебный резерв">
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
                      x.key.slice(0, 10) + "T" + x.key.slice(-5) + ":00+03:00",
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
            Осталось {quotaLeft} из {current.quota} по квоте на этот рейс ·
            резерв снимается за {current.release} мин до отправления.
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
            needsApproval ? "Отправить на согласование" : "Запросить резерв",
          )}
        </form>
      )}
    </Panel>
  );
}

export function HoldList({ s, can, run }) {
  const { holds } = s.desk;
  return (
    <Panel title="История и остатки">
      <Table
        heads="Рейс|Сотрудник|Статус|До|Запрос / выдано / резерв|Действия"
        rows={holds.map((h) => [
          label(h.key),
          <>
            {h.actor}
            <small>{h.reason}</small>
          </>,
          h.status,
          shortTime(h.expires),
          [h.initial, h.spent, h.status === "Активен" ? h.n : 0].join(" / "),
          h.status === "На согласовании" && can(7) ? (
            <>
              <button onClick={() => run("approve", { id: h.id, yes: true })}>
                Согласовать
              </button>
              <button onClick={() => run("approve", { id: h.id, yes: false })}>
                Отклонить
              </button>
            </>
          ) : h.status === "На согласовании" && h.actor === s.email ? (
            <button
              onClick={() => run("releaseHold", { id: h.id }, "Запрос отозван")}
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
    </Panel>
  );
}
