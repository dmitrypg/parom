import React from "react";
import { shortDate } from "../lib/format.js";
import { routes, types } from "../lib/trips.js";
import Field from "../ui/Field";

/** Name of a departure by its key "day|route|type|time". */
export const label = (k) => {
  if (!k) return "Все рейсы";
  let [d, r, v, t] = k.split("|");
  return [shortDate(d), t, routes[r], types[v]].join(" · ");
};
export const sum = (list, k) => list.reduce((a, x) => a + (x[k] || 0), 0);
export const data = (e) => {
  e.preventDefault();
  return Object.fromEntries(new FormData(e.currentTarget));
};
export const input = (
  name,
  title,
  value = "",
  kind = "number",
  required = true,
) => (
  <Field
    key={name}
    name={name}
    title={title}
    kind={kind}
    value={value}
    required={required}
    min={kind === "number" ? 0 : undefined}
  />
);
export const sel = (name, title, values, value, onChange) => (
  <Field
    name={name}
    title={title}
    kind={values}
    value={value}
    onChange={onChange}
  />
);
export const ranges = (arr) => [[-1, "Все"], ...arr.map((x, i) => [i, x])];
export function Table({ heads, rows }) {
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
