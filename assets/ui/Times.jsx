import React from "react";
import { seats } from "../lib/format.js";

/** Departures of one day. current is the key of the trip the passenger already has. */
export default function Times({ rows, current, pressed, disabled, onPick }) {
  // A departure with a negative limit is not shown.
  return rows
    .filter((x) => x.limit >= 0)
    .map((x) => (
      <button
        type="button"
        key={x.key}
        aria-pressed={pressed(x)}
        disabled={disabled(x)}
        onClick={() => onPick(x)}
      >
        {x.time}
        <small>
          {x.key === current
            ? "Текущий"
            : x.closed
              ? "Закрыто"
              : x.free
                ? seats(x.free)
                : "Нет мест"}
        </small>
      </button>
    ));
}
