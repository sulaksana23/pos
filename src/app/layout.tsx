import type { Metadata } from "next";
import "./globals.css";

export const metadata: Metadata = {
  title: "Project POS",
  description: "Point of sale, inventory, purchasing, and reporting in one compact workspace.",
};

export default function RootLayout({ children }: Readonly<{ children: React.ReactNode }>) {
  return <html lang="id"><body>{children}</body></html>;
}
