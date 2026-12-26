import React from "react";
import { ChevronDown, Phone, Ticket, UserRound, Waves } from "lucide-react";
import Contacts from "./Contacts";

export default function Header({
  signedIn,
  preview,
  contacts,
  contactsOpen,
  onContacts,
  onTickets,
  onAccount,
}) {
  return (
    <header>
      <nav>
        <button className="brand" onClick={() => window.scrollTo(0, 0)}>
          <span>
            <Waves />
          </span>
          Пролив
        </button>
        <button
          className="active"
          onClick={() => document.getElementById("book").scrollIntoView()}
        >
          Бронирование
        </button>
        <button onClick={onTickets}>
          <Ticket />
          Мои билеты
        </button>
        <button className="user" onClick={onAccount}>
          <UserRound />
          {signedIn ? (
            "Кабинет"
          ) : (
            <>
              {" "}
              <span>Регистрация / </span>Вход
            </>
          )}
        </button>
        <button className="contacts" onClick={onContacts}>
          <Phone />
          Контакты
          <ChevronDown />
        </button>
        {contactsOpen && (
          <aside>
            <Contacts list={contacts} place="header" />
            {preview && <small>Условные контакты</small>}
          </aside>
        )}
      </nav>
    </header>
  );
}
