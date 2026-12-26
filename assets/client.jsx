import React from "react"
import {createRoot} from "react-dom/client"
import "./globals.css"
import "@fontsource-variable/manrope/index.css"
import Portal from "./Portal"
const [,section]=location.pathname.split('/')
const portal=['staff','admin'].includes(section)?section:'passenger'
createRoot(document.getElementById("root")).render(<Portal portal={portal}/>)
