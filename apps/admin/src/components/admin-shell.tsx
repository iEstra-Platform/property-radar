"use client";
import { navigateSession } from "@propertyradar/api-client";
import { useState, type ReactNode } from "react";
import Link from "next/link";
import { api, errorMessage } from "@propertyradar/api-client";
import {
  Alert,
  AppBar,
  Box,
  Drawer,
  Toolbar,
  Typography,
  List,
  ListItemButton,
  ListItemText,
  Button,
} from "@mui/material";
const width = 240;
export function AdminShell({
  children,
  permissions,
}: {
  children: ReactNode;
  permissions: string[];
}) {
  const [open, setOpen] = useState(false);
  const [feedback, setFeedback] = useState("");
  const navigation = (
    <Box component="nav" aria-label="Administration navigation" sx={{ p: 2 }}>
      <Typography variant="subtitle2" sx={{ p: 2 }}>
        PropertyRadar PH
      </Typography>
      <List>
        {[
          ["/", "Platform activity", "admin.access"],
          ["/users", "Users", "users.read"],
          ["/administrators", "Administrators", "users.read"],
          ["/organizations", "Organizations", "organizations.read"],
          ["/roles", "Roles and permissions", "roles.read"],
          ["/account-activity", "Account activity", "activity.read"],
          [
            "/verification-requests",
            "Verification requests",
            "verification.read",
          ],
          ["/marketplace/business-profiles", "Business profile verification", "verification.read"],
          ["/audit-logs", "Audit logs", "audit.read"],
          ["/reports", "Financial reports", "reporting.read"],
          ["/reports/transactions", "Payment transactions", "reporting.read"],
          ["/reports/exports", "Report exports", "reporting.export"],
          ...[
            ["plans", "Plans"], ["plan-versions", "Plan versions"], ["features", "Features"], ["grants", "Entitlement grants"],
            ["accounts", "Billing accounts"], ["subscriptions", "Subscriptions"], ["invoices", "Invoices"],
            ["payments", "Payments"], ["refunds", "Refunds"], ["webhook-events", "Webhook events"],
            ["reconciliation-exceptions", "Reconciliation exceptions"],
          ].map(([resource, label]) => [`/billing/${resource}`, label!, resource === "refunds" ? "billing.refunds.manage" : resource === "reconciliation-exceptions" ? "billing.reconciliation.read" : "billing.read"]),
          ...[
            ["sources", "Data sources"],
            ["schedules", "Collection schedules"],
            ["runs", "Ingestion runs"],
            ["failed-jobs", "Failed jobs"],
            ["raw-records", "Raw source records"],
            ["extraction-review", "Extraction review"],
            ["duplicates", "Duplicate candidates"],
            ["conflicts", "Data conflicts"],
            ["verification-queue", "Verification queue"],
            ["ai-usage", "AI usage and cost"],
            ["ai-budgets", "AI budgets"],
            ["source-health", "Source health"],
          ].map(([resource, label]) => [`/ingestion/${resource}`, label!, "ingestion.read"]),
          ...[
            ["/condo-sources", "Condo data sources"],
            ["/properties", "Properties"],
            ["/listings", "Listings"],
            ["/foreclosures", "Foreclosures"],
            ["/auctions", "Auctions"],
            ["/property-types", "Property types"],
            ["/locations", "Locations"],
            ["/listing-verification", "Listing verification"],
            ["/reported-listings", "Reported listings"],
            ["/listing-history", "Listing history"],
          ].map(([href, label]) => [href!, label!, "catalog.read"]),
          ...[
            ["/condo-developers", "Condo developers"],
            ["/condo-developments", "Condo developments"],
            ["/condo-towers", "Towers"],
            ["/condo-unit-types", "Unit types"],
            ["/condo-offers", "Condo offers"],
            ["/condo-promotions", "Promotions"],
            ["/condo-payment-schedules", "Property payment schedules"],
            ["/condo-construction-updates", "Construction updates"],
            ["/condo-turnover-schedules", "Turnover schedules"],
            ["/condo-regulatory-documents", "Regulatory documents"],
            ["/condo-verification-records", "Verification records"],
          ].map(([href, label]) => [href!, label!, "condo.read"]),
          ["/security", "Confirm identity", "admin.access"],
        ]
          .filter(([, , permission]) => permissions.includes(permission!))
          .map(([href, label]) => (
            <ListItemButton
              key={href}
              component={Link}
              href={href!}
              onClick={() => setOpen(false)}
            >
              <ListItemText primary={label} />
            </ListItemButton>
          ))}
        <ListItemButton
          onClick={async () => {
            try {
              await api("/auth/logout", { method: "POST" });
              navigateSession("/login");
            } catch (error) {
              setFeedback(errorMessage(error));
            }
          }}
        >
          <ListItemText primary="Sign out" />
        </ListItemButton>
      </List>
    </Box>
  );
  return (
    <Box sx={{ display: "flex", minHeight: "100vh" }}>
      <AppBar
        position="fixed"
        color="inherit"
        elevation={0}
        sx={{
          borderBottom: 1,
          borderColor: "divider",
          zIndex: (theme) => theme.zIndex.drawer + 1,
        }}
      >
        <Toolbar>
          <Button
            aria-label="Open navigation"
            onClick={() => setOpen(true)}
            sx={{ display: { sm: "none" }, mr: 2 }}
          >
            Menu
          </Button>
          <Typography component="div" variant="h6">
            Administration
          </Typography>
        </Toolbar>
      </AppBar>
      <Drawer
        variant="permanent"
        sx={{
          display: { xs: "none", sm: "block" },
          width,
          "& .MuiDrawer-paper": { width, pt: 8 },
        }}
      >
        {navigation}
      </Drawer>
      <Drawer
        open={open}
        onClose={() => setOpen(false)}
        sx={{ display: { sm: "none" }, "& .MuiDrawer-paper": { width, pt: 8 } }}
      >
        {navigation}
      </Drawer>
      <Box
        component="main"
        id="main"
        sx={{ flex: 1, p: { xs: 2, md: 4 }, minWidth: 0 }}
      >
        <Toolbar />
        {feedback && <Alert severity="error">{feedback}</Alert>}
        {children}
      </Box>
    </Box>
  );
}
