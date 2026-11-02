"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";
import { ArrowRight, Barcode, ChartNoAxesCombined, CircleCheck, Package, ShieldCheck } from "lucide-react";

export function AuthForm({ mode }: { mode: "login" | "register" }) {
  const router = useRouter();
  const [error, setError] = useState("");
  const [loading, setLoading] = useState(false);
  const register = mode === "register";

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setError("");
    const form = new FormData(event.currentTarget);
    if (register && form.get("password") !== form.get("confirmation")) { setError("Konfirmasi password belum cocok."); return; }
    setLoading(true);
    try {
      const response = await fetch("/api/auth/" + mode, { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ name: form.get("name"), email: form.get("email"), password: form.get("password"), adminToken: form.get("adminToken") }) });
      const result = await response.json();
      if (!response.ok) throw new Error(result.error ?? "Tidak dapat memproses akun.");
      router.replace("/dashboard");
      router.refresh();
    } catch (caught) { setError(caught instanceof Error ? caught.message : "Terjadi kesalahan."); }
    finally { setLoading(false); }
  }

  return <main className="grid min-h-screen bg-white lg:grid-cols-[1.08fr_.92fr]">
    <section className="relative hidden overflow-hidden bg-[#123d31] p-12 text-white lg:flex lg:flex-col lg:justify-between">
      <div className="absolute -right-24 -top-20 h-96 w-96 rounded-full border border-white/10" />
      <div className="absolute -bottom-44 -left-24 h-[34rem] w-[34rem] rounded-full border border-white/10" />
      <div className="relative flex items-center gap-3"><div className="grid h-10 w-10 place-items-center rounded-xl bg-emerald-300 text-emerald-950"><Barcode size={22} /></div><div><div className="font-bold tracking-tight">ruangkasir</div><div className="text-xs text-emerald-100/65">POS • Inventori • Laporan</div></div></div>
      <div className="relative max-w-xl"><div className="mb-5 inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/5 px-3 py-1.5 text-xs text-emerald-50"><CircleCheck size={14} /> Operasional toko, lebih teratur</div><h1 className="text-4xl font-semibold leading-tight tracking-tight">Semua yang dibutuhkan untuk menjalankan toko.</h1><p className="mt-4 max-w-md text-base leading-7 text-emerald-50/70">Kelola penjualan, stok, pembelian, pelanggan, dan laporan dalam satu ruang kerja yang ringkas.</p>
        <div className="mt-8 grid max-w-md grid-cols-2 gap-3 text-sm"><div className="rounded-xl border border-white/10 bg-white/5 p-3"><Package size={17} className="mb-2 text-emerald-200" />Stok antar gudang</div><div className="rounded-xl border border-white/10 bg-white/5 p-3"><ChartNoAxesCombined size={17} className="mb-2 text-emerald-200" />Ringkasan penjualan</div></div>
      </div>
      <div className="relative flex items-center gap-2 text-xs text-emerald-50/55"><ShieldCheck size={15} /> Sesi aman dengan akses berbasis peran</div>
    </section>
    <section className="flex min-h-screen items-center justify-center px-6 py-12">
      <div className="w-full max-w-[390px]"><div className="mb-9 lg:hidden"><div className="font-bold tracking-tight">ruangkasir</div><div className="mt-1 text-xs text-slate-500">POS • Inventori • Laporan</div></div>
        <p className="text-xs font-bold uppercase tracking-[.12em] text-emerald-700">Project POS</p><h2 className="mt-2 text-2xl font-semibold tracking-tight">{register ? "Buat akun toko" : "Selamat datang kembali"}</h2><p className="mt-2 text-sm text-slate-500">{register ? "Daftarkan akun untuk mulai mengatur operasional toko." : "Masuk untuk melanjutkan ke ruang kerja Anda."}</p>
        <form onSubmit={submit} className="mt-7 space-y-4">
          {register && <div><label className="label" htmlFor="name">Nama lengkap</label><input className="field" id="name" name="name" autoComplete="name" placeholder="Nama Anda" minLength={2} required /></div>}
          <div><label className="label" htmlFor="email">Email</label><input className="field" id="email" name="email" type="email" autoComplete="email" placeholder="nama@toko.com" required /></div>
          <div><label className="label" htmlFor="password">Password</label><input className="field" id="password" name="password" type="password" autoComplete={register ? "new-password" : "current-password"} placeholder={register ? "Minimal 8 karakter" : "Masukkan password"} minLength={register ? 8 : 1} required /></div>
          {register && <div><label className="label" htmlFor="confirmation">Konfirmasi password</label><input className="field" id="confirmation" name="confirmation" type="password" autoComplete="new-password" placeholder="Ulangi password" required /></div>}
          {register && <div><label className="label" htmlFor="adminToken">Kode setup admin <span className="font-normal text-slate-400">(opsional)</span></label><input className="field" id="adminToken" name="adminToken" type="password" autoComplete="off" placeholder="Hanya untuk akun administrator" /><p className="mt-1 text-[10px] text-slate-400">Kasir dapat membiarkan bagian ini kosong.</p></div>}
          {error && <p role="alert" className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{error}</p>}
          <button className="btn-primary flex w-full items-center justify-center gap-2 py-2.5" disabled={loading}>{loading ? "Memproses…" : register ? "Buat akun" : "Masuk"}<ArrowRight size={16} /></button>
        </form>
        <p className="mt-6 text-center text-sm text-slate-500">{register ? "Sudah memiliki akun?" : "Belum memiliki akun?"} <Link className="font-semibold text-emerald-700 hover:text-emerald-800" href={register ? "/login" : "/register"}>{register ? "Masuk" : "Daftar gratis"}</Link></p>
      </div>
    </section>
  </main>;
}
