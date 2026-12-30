import { number, rupiah } from '../../lib/format';
import type { KasirProduct, ProductUnit } from '../../lib/kasir';
import Icon from '../Icon';
import ProductImage from '../ProductImage';

/** The products to tap, with how many of each are in the cart. */
export default function ProductGrid({
    products,
    catalogEmpty,
    keyword,
    cartQty,
    onPick,
    onPickUnit,
}: {
    products: KasirProduct[];
    /** There is nothing to sell at all, rather than nothing matching the search. */
    catalogEmpty: boolean;
    keyword: string;
    cartQty: (productId: number) => number;
    onPick: (product: KasirProduct) => void;
    onPickUnit: (product: KasirProduct, unit: ProductUnit) => void;
}) {
    return catalogEmpty ? (
        <div className="flex h-full items-center justify-center rounded-xl border border-dashed border-slate-300 bg-white/60 p-8">
            <div className="text-center">
                <Icon name="box" className="mx-auto block size-7 text-slate-300" />
                <p className="mt-2 text-xs font-medium text-slate-600">Belum ada produk aktif</p>
            </div>
        </div>
    ) : products.length === 0 ? (
        <div className="flex h-full items-center justify-center rounded-xl border border-dashed border-slate-300 bg-white/60 p-8">
            <div className="text-center">
                <Icon name="search" className="mx-auto block size-7 text-slate-300" />
                <p className="mt-2 text-xs font-medium text-slate-600">Tidak ada produk yang cocok</p>
                <p className="mt-0.5 text-[11px] text-slate-400">Coba kata kunci lain, mis. "{keyword}"</p>
            </div>
        </div>
    ) : (
        <div className="grid grid-cols-2 gap-2.5 pb-1 sm:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5">
            {products.map((product) => {
                const qty = cartQty(product.id);
                const soldOut = product.stock <= 0;
                return (
                    <div key={product.id} className="flex flex-col gap-1">
                        <button
                            type="button"
                            disabled={soldOut}
                            onClick={() => onPick(product)}
                            className={`group relative flex flex-col rounded-xl border p-3 text-left transition duration-150 active:scale-[0.98] max-lg:rounded-2xl ${soldOut ? 'cursor-not-allowed border-dashed border-slate-200 bg-slate-50/70 opacity-70' : 'border-slate-200 bg-white hover:-translate-y-0.5 hover:border-cyan-300 hover:shadow-[0_2px_4px_rgba(15,23,42,0.04),0_16px_30px_-18px_rgba(8,145,178,0.35)]'}`}
                        >
                            <span
                                className={`absolute top-2.5 right-2.5 rounded-full px-1.5 py-0.5 text-[10px] leading-none font-semibold ${soldOut ? 'bg-rose-50 text-rose-700 ring-1 ring-rose-200' : product.stock <= 5 ? 'bg-amber-50 text-amber-700 ring-1 ring-amber-200' : 'bg-slate-100 text-slate-500'}`}
                            >
                                {soldOut ? 'Habis' : `Stok ${number(product.stock)}`}
                            </span>
                            {product.image ? (
                                <div className="aspect-[4/3] w-full overflow-hidden rounded-xl bg-slate-100">
                                    <ProductImage src={product.image} alt={product.name} />
                                </div>
                            ) : (
                                <div className="flex size-9 items-center justify-center rounded-xl bg-cyan-50 text-sm font-semibold text-cyan-700">
                                    {product.name.slice(0, 1).toUpperCase()}
                                </div>
                            )}
                            <p className="mt-2.5 truncate text-[13px] font-medium text-slate-800" title={product.name}>
                                {product.name}
                            </p>
                            <p className="truncate text-[10px] text-slate-400">{product.category ?? product.sku}</p>
                            {product.has_expired && (
                                <p className="truncate text-[10px] font-semibold text-rose-700">
                                    Cek tanggal: ada yang lewat
                                </p>
                            )}
                            <div className="mt-1.5 flex items-center justify-between gap-2">
                                <p className="text-sm font-semibold text-slate-900 tabular-nums">
                                    {rupiah(product.price)}
                                </p>
                                <span
                                    className={`flex h-6 min-w-6 items-center justify-center rounded-lg px-1 text-[11px] font-bold transition ${qty > 0 ? 'bg-cyan-600 text-white shadow-[0_4px_10px_-4px_rgba(8,145,178,0.8)]' : soldOut ? 'border border-slate-200 bg-white text-slate-300' : 'border border-slate-200 bg-white text-slate-400 group-hover:border-cyan-400 group-hover:text-cyan-600'}`}
                                >
                                    {qty > 0 ? qty : '+'}
                                </span>
                            </div>
                            {product.modifier_groups.length > 0 && (
                                <p className="mt-1 text-[10px] font-medium text-cyan-600">Punya varian/tambahan</p>
                            )}
                        </button>
                        {product.units.length > 0 && (
                            <div className="flex flex-wrap gap-1">
                                {product.units.map((unit) => (
                                    <button
                                        key={unit.id}
                                        type="button"
                                        disabled={product.stock - qty < unit.qty}
                                        onClick={() => onPickUnit(product, unit)}
                                        className="rounded-md border border-cyan-200 bg-cyan-50 px-1.5 py-0.5 text-[10px] font-medium text-cyan-700 transition hover:bg-cyan-100 disabled:opacity-40"
                                    >
                                        + {unit.name} ({unit.qty}) {rupiah(unit.price)}
                                    </button>
                                ))}
                            </div>
                        )}
                    </div>
                );
            })}
        </div>
    );
}
