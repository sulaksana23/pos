import { notFound } from "next/navigation";
import { WorkspaceClient } from "@/components/workspace-client";

const sections = ["dashboard", "pos", "sales", "products", "categories", "inventory", "purchases", "customers", "suppliers", "warehouses", "reports", "ai-stock", "settings", "users"];

export default async function SectionPage({ params }: { params: Promise<{ section: string }> }) {
  const { section } = await params;
  if (!sections.includes(section)) notFound();
  return <WorkspaceClient key={section} section={section} />;
}
