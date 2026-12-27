import React from "react";
import { shortTime } from "../lib/format.js";
import { live } from "../lib/trips.js";
import Panel from "../ui/Panel";
import { Table, data, input, label, sel } from "./parts";

export default function Tickets({
  s,
  admin,
  run,
  once,
  show,
  rebook,
  buttons,
  current,
  tripSelect,
  term,
  onTerm,
}) {
  const { desk } = s,
    { records } = desk,
    own = desk.holds.filter(
      (x) =>
        x.key === current?.key && x.actor === s.email && x.status === "Активен",
    );
  return (
    <>
      <Panel title="Оформление билета">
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
              {input("email", "Почта пассажира, если есть", "", "email", false)}
              {input("n", "Пассажиров", 1)}
              {sel(
                "source",
                "Источник",
                desk.sources.filter((x) => x !== "Сайт").map((x) => [x, x]),
                "Касса",
              )}
              {sel("hold", "Остаток", [
                ["", "Общий"],
                ...own.map((x) => [
                  x.id,
                  "Резерв · " + x.n + " до " + shortTime(x.expires),
                ]),
              ])}
            </div>
            <label>
              <input type="checkbox" name="consent" />
              Пассажир согласен на обработку почты и получение письма
            </label>
            <small>
              Без почты сохраните или распечатайте билет сразу после оформления.
            </small>
            {buttons("Оформить билет")}
          </form>
        )}
      </Panel>
      <Panel title="Пассажиры">
        <input
          placeholder="Номер билета или полный адрес почты"
          value={term}
          onChange={(e) => onTerm(e.target.value)}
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
                    onClick={() => show(s.tickets.find((t) => t.id === x.id))}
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
      </Panel>
    </>
  );
}
