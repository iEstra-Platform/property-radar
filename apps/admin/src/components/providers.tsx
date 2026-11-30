"use client";
import type {} from "@mui/x-data-grid/themeAugmentation";
import type { ReactNode } from "react";
import { useState } from "react";
import { createTheme, ThemeProvider, CssBaseline } from "@mui/material";
import { AppRouterCacheProvider } from "@mui/material-nextjs/v16-appRouter";
import { LocalizationProvider } from "@mui/x-date-pickers";
import { AdapterDayjs } from "@mui/x-date-pickers/AdapterDayjs";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { tokens } from "@propertyradar/design-tokens";
const theme = createTheme({
  palette: {
    primary: { main: tokens.colors.primary },
    secondary: { main: tokens.colors.secondary },
    background: {
      default: tokens.colors.background,
      paper: tokens.colors.surface,
    },
    text: { primary: tokens.colors.text, secondary: tokens.colors.muted },
    divider: tokens.colors.border,
  },
  typography: {
    fontFamily: tokens.typography.fontFamily,
    h1: { fontSize: tokens.typography.sizes.title, fontWeight: 600 },
  },
  shape: { borderRadius: tokens.radius.control },
  components: {
    MuiButton: { defaultProps: { disableElevation: true } },
    MuiInputLabel: { defaultProps: { shrink: true } },
    MuiDataGrid: { defaultProps: { density: "compact" } },
  },
});
export function Providers({ children }: { children: ReactNode }) {
  const [queryClient] = useState(
    () =>
      new QueryClient({
        defaultOptions: {
          queries: { retry: 1, staleTime: 30000, refetchOnWindowFocus: false },
        },
      }),
  );
  return (
    <AppRouterCacheProvider>
      <ThemeProvider theme={theme}>
        <CssBaseline />
        <LocalizationProvider dateAdapter={AdapterDayjs}>
          <QueryClientProvider client={queryClient}>
            {children}
          </QueryClientProvider>
        </LocalizationProvider>
      </ThemeProvider>
    </AppRouterCacheProvider>
  );
}
