import React from "react";
import { kinds, types } from "../lib/trips.js";

/** offered holds the indexes of the types to show. */
export default function TransportPicker({ offered, value, ready, onChange }) {
  return (
    <div>
      <b>Вид транспорта</b>
      <div className="options transport">
        {offered.map((i) => (
          <button
            key={types[i]}
            type="button"
            aria-pressed={value === i}
            onClick={() => onChange(i)}
          >
            {kinds[i] ? <img src={kinds[i]} alt="" /> : null}
            {types[i]}
          </button>
        ))}
      </div>
      {ready && !offered.length && (
        <div className="warn">По этому направлению рейсов нет.</div>
      )}
    </div>
  );
}
