import { BillingPortal } from "../../../../features/billing/portal";
export const metadata = { title: "Billing history" };
export default function Page() { return <BillingPortal view="invoices" />; }
