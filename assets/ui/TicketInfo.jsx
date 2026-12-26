import React from "react";
import { longDate } from "../lib/format.js";
import { routes, types } from "../lib/trips.js";

export default function TicketInfo({ ticket }) {
  return (
    <>
      <h2>{routes[ticket.r]}</h2>
      <p>
        {types[ticket.v]} · {longDate(ticket.d)} в {ticket.time}
      </p>
      <strong>
        {ticket.status} · № {ticket.id}
      </strong>
      <p>
        Пассажиров — {ticket.n} · Места — {ticket.seats.join(", ")}
      </p>
    </>
  );
}
