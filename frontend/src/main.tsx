import "@/i18n";
import "@/index.css";

import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import { registerSW } from "virtual:pwa-register";

import { App } from "@/app/App";

const container = document.getElementById("root");

if (container === null) {
  throw new Error("Root element #root is missing in index.html.");
}

createRoot(container).render(
  <StrictMode>
    <App />
  </StrictMode>,
);

void registerSW({ immediate: true });
