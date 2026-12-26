import React from "react";
import { longDate } from "../lib/format.js";
import { routes, types } from "../lib/trips.js";

export default function Trip({ title, trip }) {
  return (
    <div className="trip">
      <small>{title}</small>
      <b>{routes[trip.r]}</b>
      <span>
        {types[trip.v]} · {longDate(trip.d)} в {trip.time}
      </span>
    </div>
  );
}
