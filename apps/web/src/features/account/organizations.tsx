"use client";
import { useRouter } from "next/navigation";
import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useState } from "react";
import { api, errorMessage } from "@propertyradar/api-client";
import { useApiData, useSession } from "@propertyradar/api-client/react";
import type { ApiSuccess, CursorPage } from "@propertyradar/shared-types";
import { Button } from "../../components/atoms";
import { RequestForm } from "./request-form";
interface Organization {
  id: string;
  name: string;
  type: string;
  status: string;
  verification_status: string;
  owner_id?: string;
  roles?: string[];
  permissions?: string[];
  is_owner?: boolean;
  active?: boolean;
}
interface Member {
  id: string;
  name: string;
  email: string;
  role: string;
}
interface Invitation {
  id: string;
  email: string;
  role: string;
  expires_at: string;
}
export function Organizations() {
  const router = useRouter();
  const session = useSession();
  const [cursor, setCursor] = useState("");
  const orgs = useApiData<CursorPage<Organization>>(
    `/organizations${cursor ? "?cursor=" + encodeURIComponent(cursor) : ""}`,
  );
  const options =
    useApiData<ApiSuccess<{ organization_types: string[] }>>("/auth/options");
  if (session.ready && session.session && !session.session.email_verified)
    return (
      <section>
        <h1>Organizations</h1>
        <p>
          Verify your email address before creating or joining an organization.
        </p>
      </section>
    );
  return (
    <section>
      <h1>Organizations</h1>
      {orgs.error && <p role="alert">{orgs.error}</p>}
      <ul className="organization-list">
        {orgs.data?.data.map((org) => (
          <li key={org.id}>
            <Link href={`/account/organizations/${org.id}`}>{org.name}</Link>
            <p>
              {org.type.replaceAll("-", " ")} · {org.status} ·{" "}
              {org.verification_status}
            </p>
          </li>
        ))}
      </ul>
      {orgs.data?.data.length === 0 && (
        <p>You are not a member of an organization.</p>
      )}
      {cursor && <Button onClick={() => setCursor("")}>First page</Button>}
      {orgs.data?.pagination.next_cursor && (
        <Button onClick={() => setCursor(orgs.data!.pagination.next_cursor!)}>
          Next page
        </Button>
      )}
      {options.data && (
        <RequestForm
          title="Create organization"
          path="/organizations"
          fields={[
            { name: "name", label: "Organization name" },
            {
              name: "type",
              label: "Organization type",
              options: options.data.data.organization_types.map((value) => ({
                value,
                label: value.replaceAll("-", " "),
              })),
            },
          ]}
          submitLabel="Create organization"
          onSuccess={(data) =>
            router.push(`/account/organizations/${String(data.id)}`)
          }
        />
      )}
    </section>
  );
}
export function OrganizationDetails({ id }: { id: string }) {
  const org = useApiData<ApiSuccess<Organization>>(`/organizations/${id}`);
  const [page, setPage] = useState(1);
  const members = useApiData<{
    data: Member[];
    pagination: { page: number; total: number; per_page: number };
  }>(`/organizations/${id}/members?page=${page}`);
  const canManage =
    org.data?.data.permissions?.includes("members.manage") ?? false;
  const invites = useApiData<CursorPage<Invitation>>(
    canManage ? `/organizations/${id}/invitations` : null,
  );
  const [feedback, setFeedback] = useState("");
  if (!org.ready) return <p>Loading organization…</p>;
  if (!org.data) return <p role="alert">{org.error}</p>;
  const data = org.data.data;
  const roleOptions =
    data.roles?.map((value) => ({ value, label: value })) ?? [];
  return (
    <section>
      <Link href="/account/organizations">All organizations</Link>
      <h1>{data.name}</h1>
      <p>
        {data.type.replaceAll("-", " ")} · {data.status} ·{" "}
        {data.verification_status}
      </p>
      {feedback && <p role="status">{feedback}</p>}
      <Button
        onClick={async () => {
          try {
            await api(`/organizations/${id}/switch`, { method: "POST" });
            setFeedback("Organization selected.");
            org.reload();
          } catch (error) {
            setFeedback(errorMessage(error));
          }
        }}
      >
        {data.active ? "Organization selected" : "Use this organization"}
      </Button>
      {data.permissions?.includes("organization.update") && (
        <RequestForm
          title="Organization details"
          path={`/organizations/${id}`}
          method="PATCH"
          initial={{ name: data.name }}
          fields={[
            { name: "name", label: "Organization name" },
            { name: "reason", label: "Reason for change" },
          ]}
          onSuccess={org.reload}
        />
      )}
      <section className="account-section">
        <h2>Members</h2>
        {members.error && <p role="alert">{members.error}</p>}
        <ul className="organization-list">
          {members.data?.data.map((member) => (
            <li key={member.id}>
              <strong>{member.name}</strong>
              <p>
                {member.email} · {member.role}
              </p>
              {canManage && member.id !== data.owner_id && (
                <>
                  <RequestForm
                    path={`/organizations/${id}/members/${member.id}`}
                    method="PATCH"
                    initial={{ role: member.role }}
                    fields={[
                      {
                        name: "role",
                        label: "Member role",
                        options: roleOptions,
                      },
                      { name: "reason", label: "Reason for role change" },
                    ]}
                    submitLabel="Update member role"
                    onSuccess={members.reload}
                  />
                  <RequestForm
                    path={`/organizations/${id}/members/${member.id}`}
                    method="DELETE"
                    fields={[{ name: "reason", label: "Reason for removal" }]}
                    submitLabel="Remove member"
                    onSuccess={members.reload}
                  />
                </>
              )}
            </li>
          ))}
        </ul>
        {page > 1 && (
          <Button onClick={() => setPage(page - 1)}>Previous members</Button>
        )}
        {members.data &&
          page * members.data.pagination.per_page <
            members.data.pagination.total && (
            <Button onClick={() => setPage(page + 1)}>Next members</Button>
          )}
      </section>
      {canManage && (
        <section className="account-section">
          <RequestForm
            title="Invite member"
            path={`/organizations/${id}/invitations`}
            fields={[
              { name: "email", label: "Email address", type: "email" },
              {
                name: "role",
                label: "Organization role",
                options: roleOptions,
              },
            ]}
            submitLabel="Send invitation"
            onSuccess={invites.reload}
          />
          <h3>Pending invitations</h3>
          {invites.error && <p role="alert">{invites.error}</p>}
          <ul>
            {invites.data?.data.map((invite) => (
              <li key={invite.id}>
                {invite.email} · {invite.role}{" "}
                <Button
                  onClick={async () => {
                    try {
                      await api(
                        `/organizations/${id}/invitations/${invite.id}`,
                        { method: "DELETE" },
                      );
                      invites.reload();
                    } catch (error) {
                      setFeedback(errorMessage(error));
                    }
                  }}
                >
                  Revoke invitation
                </Button>
              </li>
            ))}
          </ul>
        </section>
      )}
      {data.permissions?.includes("verification.request") &&
        data.verification_status !== "verified" &&
        data.verification_status !== "pending" && (
          <RequestForm
            title="Request organization verification"
            path={`/organizations/${id}/verification`}
            fields={[
              {
                name: "statement",
                label:
                  "Business information for verification (20–1000 characters)",
              },
            ]}
            submitLabel="Submit verification request"
            onSuccess={org.reload}
          />
        )}
      {data.is_owner &&
        members.data?.data.some((member) => member.id !== data.owner_id) && (
          <RequestForm
            title="Transfer ownership"
            path={`/organizations/${id}/transfer-ownership`}
            fields={[
              {
                name: "user_id",
                label: "New owner",
                options: members.data.data
                  .filter((member) => member.id !== data.owner_id)
                  .map((member) => ({ value: member.id, label: member.name })),
              },
              { name: "password", label: "Current password", type: "password" },
              { name: "reason", label: "Reason for transfer" },
            ]}
            submitLabel="Transfer ownership"
            onSuccess={() => {
              org.reload();
              members.reload();
            }}
          />
        )}
    </section>
  );
}
export function AcceptInvitation() {
  const params = useSearchParams();
  const token = params.get("token");
  const [message, setMessage] = useState("");
  const [error, setError] = useState("");
  const [pending, setPending] = useState(false);
  return (
    <section>
      <h1>Organization invitation</h1>
      <p>
        Accept this invitation using the email address it was sent to. Your
        email must be verified.
      </p>
      {!token ? (
        <p>Use the invitation link sent to your email.</p>
      ) : (
        <Button
          disabled={pending}
          onClick={async () => {
            setPending(true);
            try {
              await api("/organizations/invitations/accept", {
                method: "POST",
                body: JSON.stringify({ token }),
              });
              setMessage("Invitation accepted.");
              history.replaceState(null, "", "/account/organizations/accept");
            } catch (error) {
              setError(errorMessage(error));
            } finally {
              setPending(false);
            }
          }}
        >
          Accept invitation
        </Button>
      )}
      {error && <p role="alert">{error}</p>}
      {message && (
        <p role="status">
          {message}{" "}
          <Link href="/account/organizations">View organizations</Link>
        </p>
      )}
    </section>
  );
}
