import React from "react";
import { routes } from "../lib/trips.js";

/** Direction, with the transport picker next to it as children. */
export default function RoutePicker({ value, onChange, children }) {
  return (
    <div className="pair">
      <div>
        <b>Направление</b>
        <div className="options">
          {routes.map((x, i) => (
            <button
              type="button"
              key={x}
              aria-pressed={value === i}
              onClick={() => onChange(i)}
            >
              {x}
            </button>
          ))}
        </div>
      </div>
      {children}
    </div>
  );
}
