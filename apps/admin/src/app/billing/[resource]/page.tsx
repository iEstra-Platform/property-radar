import { BillingResource } from "../../../features/billing/resource";
const resources = ["plans","plan-versions","features","grants","accounts","subscriptions","invoices","payments","refunds","webhook-events","reconciliation-exceptions"] as const;
export function generateStaticParams() { return resources.map(resource => ({ resource })); }
export default async function Page({ params }: { params: Promise<{ resource: string }> }) {
  const { resource } = await params;
  if (!(resources as readonly string[]).includes(resource)) return null;
  return <BillingResource resource={resource as (typeof resources)[number]} />;
}
