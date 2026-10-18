import "i18next";

import type de from "@/i18n/locales/de.json";

declare module "i18next" {
  interface CustomTypeOptions {
    defaultNS: "common";
    resources: { common: typeof de };
    strictKeyChecks: true;
  }
}
