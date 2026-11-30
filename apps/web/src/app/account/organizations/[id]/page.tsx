import { OrganizationDetails } from "../../../../features/account/organizations";
export default async function Page({
  params,
}: {
  params: Promise<{ id: string }>;
}) {
  const { id } = await params;
  return <OrganizationDetails id={id} />;
}
