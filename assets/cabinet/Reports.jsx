import React from "react";
import { Download } from "lucide-react";
import { count, shortDate } from "../lib/format.js";
import Panel from "../ui/Panel";
import { download } from "./download.js";
import { Table, sel } from "./parts";
import { heads, logs, reports } from "./reports.js";

export default function Reports({
  s,
  admin,
  run,
  H,
  flights,
  d,
  end,
  report,
  onReport,
}) {
  const { rows, totals } = reports({ s, admin, flights }),
    total = totals[report],
    common = logs.includes(report),
    fileName = common
      ? report
      : report + " " + shortDate(d) + (end === d ? "" : "–" + shortDate(end));
  return (
    <Panel>
      <div className="bar">
        {sel(
          "report",
          "Отчёт",
          Object.keys(rows).map((x) => [x, x]),
          report,
          onReport,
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
                    fileName,
                    [
                      heads[report].split("|"),
                      ...rows[report],
                      ...(total ? [["Итого: " + total[1], "", total[0]]] : []),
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
        {common
          ? "Общий журнал или справочник без фильтров."
          : "Выбранный период · " +
            count(rows[report].length, "запись", "записи", "записей") +
            "."}{" "}
        Посадка подтверждает использование билета, личность пассажира не
        устанавливается.
      </p>
      {total && (
        <p>
          <b>
            Итого: {total[0]} · {total[1]}
          </b>
        </p>
      )}
      <Table heads={heads[report]} rows={rows[report]} />
    </Panel>
  );
}
