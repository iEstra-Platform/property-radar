"use client";
import { useSession } from "@propertyradar/api-client/react";
import { AdministrationResource } from "./resource-page";
export function AdministrationHome() {
  const { session, ready } = useSession();
  if (!ready) return <p>Loading activity…</p>;
  const permissions = session?.user?.permissions ?? [];
  return permissions.includes("activity.read") ? (
    <AdministrationResource resource="account-activity" />
  ) : permissions.includes("users.read") ? (
    <AdministrationResource resource="users" />
  ) : (
    <p>Select an area from the navigation.</p>
  );
}
