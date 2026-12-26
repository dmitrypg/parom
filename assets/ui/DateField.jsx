import React, { useRef } from "react";
import { CalendarDays, ChevronDown } from "lucide-react";
import { longDate, weekday } from "../lib/format.js";
import { date } from "../lib/trips.js";

export default function DateField({ value, onChange }) {
  const input = useRef();
  return (
    <label>
      Дата поездки
      <div
        className="field date"
        onClick={(e) => {
          if (e.target !== input.current) input.current?.showPicker?.();
        }}
      >
        <CalendarDays />
        {value && longDate(value)} <small>{value && weekday(value)}</small>
        <ChevronDown />
        <input
          aria-label="Дата поездки"
          ref={input}
          type="date"
          min={date()}
          value={value}
          onChange={(e) => e.target.value && onChange(e.target.value)}
        />
      </div>
    </label>
  );
}
