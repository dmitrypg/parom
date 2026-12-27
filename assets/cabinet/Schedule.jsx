import React from "react";
import { Plus } from "lucide-react";
import { count, shortDate } from "../lib/format.js";
import Panel from "../ui/Panel";
import Departures from "./Departures";
import { data, input, sel, sum } from "./parts";

export default function Schedule({
  s,
  can,
  run,
  H,
  go,
  onOpen,
  buttons,
  d,
  end,
  picked,
  onPick: P,
}) {
  const { list } = s.desk;
  const allKeys = list.filter((x) => x.status !== "Отменён").map((x) => x.key);
  const table = (rows) => (
    <Departures
      list={rows}
      onOpen={onOpen}
      picked={picked}
      onPick={can(2) ? P : undefined}
    />
  );
  return (
    <Panel>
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
                if (x[k] !== "") patch[k] = k === "status" ? x[k] : +x[k];
              if (!Object.keys(patch).length) return H("Укажите параметры");
              if (
                patch.status === "Отменён" &&
                !confirm("Аннулировать билеты и резервы выбранных рейсов?")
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
            {input("release", "Освобождение, мин", "", "number", false)}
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
              {input("day", "Новая дата", picked[0].slice(0, 10), "date")}
              {input("time", "Новое время", picked[0].slice(-5), "time")}
              {buttons("Перенести рейс")}
            </form>
          )}
        </>
      )}
      {d === end
        ? table(list)
        : [...new Set(list.map((x) => x.d))]
            .map((day) => [day, list.filter((x) => x.d === day)])
            .map(([day, trips], i) => (
              <details key={day} open={i === 0} className="day">
                <summary>
                  <b>{shortDate(day)}</b> ·{" "}
                  {count(trips.length, "рейс", "рейса", "рейсов")} · свободно{" "}
                  {sum(trips, "free")}
                </summary>
                {table(trips)}
              </details>
            ))}
    </Panel>
  );
}
