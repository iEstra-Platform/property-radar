import { IngestionResourcePage } from "../../../features/ingestion/resource-page";

export default async function IngestionPage({ params }: { params: Promise<{ resource: string }> }) {
  const { resource } = await params;
  return <IngestionResourcePage resource={resource} />;
}
