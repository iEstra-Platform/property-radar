import { BillingPortal } from "../../../../features/billing/portal";
export const metadata = { title: "Payment history" };
export default function Page() { return <BillingPortal view="payments" />; }
