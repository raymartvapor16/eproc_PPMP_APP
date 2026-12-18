import React, { useState, useEffect, useCallback } from 'react';
import { ppmpService } from '../../services/api';
import { StatusBadge, formatCurrency } from '../../components/UI/StatusBadge';
import { getStandardFiscalYears } from '../../utils/fiscalYears';
import {
    Trash2,
    RotateCcw,
    Search,
    RefreshCw,
    AlertTriangle,
    Clock,
    ShieldAlert,
    CheckCircle2,
    Loader2,
    ArrowLeft,
    X,
} from 'lucide-react';

const formatDateTime = (iso) => {
    if (!iso) return '—';
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) return String(iso);
    return d.toLocaleString('en-PH', {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};

const formatShortDate = (iso) => {
    if (!iso) return '—';
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) return String(iso);
    return d.toLocaleDateString('en-PH', {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
    });
};

export const PPMPRecycleBinPage = ({ user, onNavigate }) => {
    const [ppmps, setPpmps] = useState([]);
    const [loading, setLoading] = useState(true);
    const [retentionMonths, setRetentionMonths] = useState(6);
    const [search, setSearch] = useState('');
    const [fiscalYearFilter, setFiscalYearFilter] = useState('');
    const [feedback, setFeedback] = useState(null); // { type: 'success' | 'error', message: string }

    const [restoreTarget, setRestoreTarget] = useState(null);
    const [restoring, setRestoring] = useState(false);

    const [forceDeleteTarget, setForceDeleteTarget] = useState(null);
    const [forceDeleting, setForceDeleting] = useState(false);

    const isSuperAdmin = user?.role === 'super_admin';

    const loadRecycleBin = useCallback(async () => {
        if (!isSuperAdmin) {
            setLoading(false);
            return;
        }
        setLoading(true);
        try {
            const params = {};
            if (search.trim()) params.search = search.trim();
            if (fiscalYearFilter) params.fiscal_year = fiscalYearFilter;

            const res = await ppmpService.getRecycleBin(params);
            setPpmps(res.data?.ppmps || []);
            if (res.data?.retention_months) {
                setRetentionMonths(res.data.retention_months);
            }
        } catch (err) {
            console.error('Failed to load PPMP Recycle Bin:', err);
            setFeedback({
                type: 'error',
                message: err.response?.data?.message || 'Failed to load Recycle Bin records.',
            });
        } finally {
            setLoading(false);
        }
    }, [isSuperAdmin, search, fiscalYearFilter]);

    useEffect(() => {
        const timer = setTimeout(() => {
            loadRecycleBin();
        }, 200);
        return () => clearTimeout(timer);
    }, [loadRecycleBin]);

    const handleConfirmRestore = async () => {
        if (!restoreTarget || restoring) return;
        setRestoring(true);
        setFeedback(null);
        try {
            const res = await ppmpService.restoreFromRecycleBin(restoreTarget.uuid);
            setFeedback({
                type: 'success',
                message: res.data?.message || `PPMP "${restoreTarget.tracking_number || restoreTarget.title}" restored successfully.`,
            });
            setRestoreTarget(null);
            await loadRecycleBin();
            window.dispatchEvent(new CustomEvent('app:data_reload'));
        } catch (err) {
            setFeedback({
                type: 'error',
                message: err.response?.data?.message || 'Failed to restore PPMP.',
            });
        } finally {
            setRestoring(false);
        }
    };

    const handleConfirmForceDelete = async () => {
        if (!forceDeleteTarget || forceDeleting) return;
        setForceDeleting(true);
        setFeedback(null);
        try {
            const res = await ppmpService.forceDeleteFromRecycleBin(forceDeleteTarget.uuid);
            setFeedback({
                type: 'success',
                message: res.data?.message || `PPMP "${forceDeleteTarget.tracking_number || forceDeleteTarget.title}" permanently deleted.`,
            });
            setForceDeleteTarget(null);
            await loadRecycleBin();
        } catch (err) {
            setFeedback({
                type: 'error',
                message: err.response?.data?.message || 'Failed to permanently delete PPMP.',
            });
        } finally {
            setForceDeleting(false);
        }
    };

    if (!isSuperAdmin) {
        return (
            <div className="bg-white rounded-2xl border border-rose-200 p-10 text-center space-y-3 shadow-xs">
                <ShieldAlert className="w-10 h-10 text-rose-500 mx-auto" />
                <h3 className="text-base font-extrabold text-slate-900">Super Administrator Access Only</h3>
                <p className="text-xs text-slate-500 max-w-md mx-auto">
                    Only Super Administrators can access the PPMP Recycle Bin and restore or permanently delete PPMP records.
                </p>
                {onNavigate && (
                    <button
                        type="button"
                        onClick={() => onNavigate('ppmps')}
                        className="inline-flex items-center gap-1.5 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-xs font-bold transition cursor-pointer"
                    >
                        <ArrowLeft className="w-3.5 h-3.5" />
                        Back to PPMP Management List
                    </button>
                )}
            </div>
        );
    }

    const fiscalYearOptions = getStandardFiscalYears();

    return (
        <div className="space-y-5">
            {/* Header Card */}
            <div className="bg-white rounded-xl border border-slate-200 shadow-2xs p-5 flex flex-wrap items-center justify-between gap-4">
                <div className="flex items-start gap-3">
                    <div className="w-10 h-10 rounded-xl bg-rose-50 border border-rose-200 flex items-center justify-center text-rose-600 shrink-0">
                        <Trash2 className="w-5 h-5" />
                    </div>
                    <div>
                        <div className="flex items-center gap-2 flex-wrap">
                            <h1 className="text-base sm:text-lg font-extrabold text-slate-900">
                                PPMP Recycle Bin
                            </h1>
                            <span className="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-rose-100 text-rose-800 border border-rose-200">
                                {ppmps.length} {ppmps.length === 1 ? 'Item' : 'Items'}
                            </span>
                        </div>
                        <p className="text-xs text-slate-500 mt-0.5">
                            Deleted PPMPs are stored here for <strong>{retentionMonths} months</strong> before being automatically and permanently deleted. You can restore any PPMP at any time before expiration.
                        </p>
                    </div>
                </div>

                <div className="flex items-center gap-2">
                    {onNavigate && (
                        <button
                            type="button"
                            onClick={() => onNavigate('ppmps')}
                            className="inline-flex items-center gap-1.5 px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg text-xs font-bold transition cursor-pointer"
                        >
                            <ArrowLeft className="w-3.5 h-3.5" />
                            Back to PPMP List
                        </button>
                    )}
                    <button
                        type="button"
                        onClick={loadRecycleBin}
                        disabled={loading}
                        className="inline-flex items-center gap-1.5 px-3 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 rounded-lg text-xs font-bold transition cursor-pointer disabled:opacity-50"
                    >
                        <RefreshCw className={`w-3.5 h-3.5 ${loading ? 'animate-spin' : ''}`} />
                        Refresh
                    </button>
                </div>
            </div>

            {/* Retention Policy Banner */}
            <div className="bg-amber-50 border border-amber-200 rounded-xl px-4 py-3 flex items-start gap-2.5 text-xs text-amber-900">
                <Clock className="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
                <div>
                    <span className="font-bold">Automatic {retentionMonths}-Month Permanent Deletion Policy:</span>{' '}
                    Any PPMP remaining in the Recycle Bin for {retentionMonths} months is automatically purged permanently along with its uploaded files. Click <strong>Restore</strong> to move a PPMP back to the active PPMP Management List with all its items, attachments, and history intact.
                </div>
            </div>

            {feedback && (
                <div
                    className={`rounded-xl border px-4 py-3 text-xs font-semibold flex items-center justify-between gap-2 ${
                        feedback.type === 'success'
                            ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
                            : 'bg-rose-50 border-rose-200 text-rose-800'
                    }`}
                >
                    <div className="flex items-center gap-2">
                        {feedback.type === 'success' ? (
                            <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
                        ) : (
                            <AlertTriangle className="w-4 h-4 text-rose-600 shrink-0" />
                        )}
                        <span>{feedback.message}</span>
                    </div>
                    <button
                        type="button"
                        onClick={() => setFeedback(null)}
                        className="p-1 rounded hover:bg-black/5 cursor-pointer"
                    >
                        <X className="w-3.5 h-3.5" />
                    </button>
                </div>
            )}

            {/* Filter Bar */}
            <div className="bg-white rounded-xl border border-slate-200 shadow-2xs p-4 grid grid-cols-1 md:grid-cols-3 gap-3">
                <div className="relative md:col-span-2">
                    <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                    <input
                        type="text"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Search deleted PPMP by Tracker No., Title, Office, or Reason..."
                        className="w-full pl-9 pr-3 py-2 border border-slate-300 rounded-lg text-xs focus:ring-2 focus:ring-blue-500 focus:outline-none"
                    />
                </div>
                <select
                    value={fiscalYearFilter}
                    onChange={(e) => setFiscalYearFilter(e.target.value)}
                    className="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs bg-white focus:ring-2 focus:ring-blue-500 focus:outline-none"
                >
                    <option value="">All Fiscal Years</option>
                    {fiscalYearOptions.map((fy) => (
                        <option key={fy} value={fy}>
                            CY {fy}
                        </option>
                    ))}
                </select>
            </div>

            {/* Table Card */}
            <div className="bg-white rounded-xl border border-slate-200 shadow-2xs overflow-hidden">
                <div className="overflow-x-auto">
                    <table className="w-full text-left border-collapse">
                        <thead>
                            <tr className="bg-slate-50 border-b border-slate-200 text-[11px] font-extrabold uppercase tracking-wider text-slate-600">
                                <th className="p-3.5">Tracker No.</th>
                                <th className="p-3.5">Title / Description</th>
                                <th className="p-3.5">Office / Unit</th>
                                <th className="p-3.5">Total Allocation</th>
                                <th className="p-3.5">Status</th>
                                <th className="p-3.5">Deleted Info</th>
                                <th className="p-3.5">Auto-Delete In</th>
                                <th className="p-3.5 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-200 text-xs">
                            {loading ? (
                                <tr>
                                    <td colSpan={8} className="p-10 text-center text-slate-500">
                                        <div className="inline-flex items-center gap-2">
                                            <Loader2 className="w-4 h-4 animate-spin text-blue-600" />
                                            <span>Loading Recycle Bin...</span>
                                        </div>
                                    </td>
                                </tr>
                            ) : ppmps.length === 0 ? (
                                <tr>
                                    <td colSpan={8} className="p-12 text-center">
                                        <Trash2 className="w-8 h-8 text-slate-300 mx-auto mb-2" />
                                        <div className="text-sm font-bold text-slate-700">Recycle Bin is Empty</div>
                                        <p className="text-xs text-slate-500 mt-1">
                                            No deleted PPMP records match your current filter.
                                        </p>
                                    </td>
                                </tr>
                            ) : (
                                ppmps.map((ppmp) => {
                                    const daysLeft = Number(ppmp.days_remaining ?? 0);
                                    const badgeTone =
                                        daysLeft <= 7
                                            ? 'bg-rose-100 text-rose-800 border-rose-300'
                                            : daysLeft <= 30
                                                ? 'bg-amber-100 text-amber-800 border-amber-300'
                                                : 'bg-slate-100 text-slate-700 border-slate-200';

                                    return (
                                        <tr key={ppmp.id} className="hover:bg-slate-50/80 transition">
                                            <td className="p-3.5 align-top whitespace-nowrap">
                                                <div className="font-mono font-bold text-blue-800">
                                                    {ppmp.tracking_number || `PPMP #${ppmp.ppmp_number || ppmp.id}`}
                                                </div>
                                                <div className="text-[11px] text-slate-500 mt-0.5">
                                                    CY {ppmp.fiscal_year || '—'} {ppmp.plan_type ? `(${ppmp.plan_type})` : ''}
                                                </div>
                                            </td>
                                            <td className="p-3.5 align-top max-w-xs">
                                                <div className="font-bold text-slate-900 break-words">
                                                    {ppmp.title || 'Untitled PPMP'}
                                                </div>
                                                {ppmp.delete_reason && (
                                                    <div className="mt-1 text-[11px] text-rose-700 bg-rose-50 border border-rose-100 rounded px-2 py-1">
                                                        <span className="font-bold">Reason:</span> {ppmp.delete_reason}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="p-3.5 align-top max-w-[200px]">
                                                <div className="font-semibold text-slate-800 break-words">
                                                    {ppmp.office?.name || ppmp.implementing_unit || '—'}
                                                </div>
                                                {ppmp.creator?.name && (
                                                    <div className="text-[11px] text-slate-500 mt-0.5">
                                                        Prepared by: {ppmp.creator.name}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="p-3.5 align-top whitespace-nowrap font-mono font-bold text-slate-900">
                                                {formatCurrency(parseFloat(ppmp.total_budget) || 0)}
                                            </td>
                                            <td className="p-3.5 align-top whitespace-nowrap">
                                                <StatusBadge status={ppmp.status} />
                                            </td>
                                            <td className="p-3.5 align-top whitespace-nowrap">
                                                <div className="font-semibold text-slate-800">
                                                    {formatDateTime(ppmp.deleted_at)}
                                                </div>
                                                <div className="text-[11px] text-slate-500 mt-0.5">
                                                    By: {ppmp.deleted_by_user?.name || 'Super Administrator'}
                                                </div>
                                            </td>
                                            <td className="p-3.5 align-top whitespace-nowrap">
                                                <span className={`inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold border ${badgeTone}`}>
                                                    <Clock className="w-3 h-3" />
                                                    {daysLeft} {daysLeft === 1 ? 'day' : 'days'} left
                                                </span>
                                                <div className="text-[10px] text-slate-500 mt-1">
                                                    Purge on {formatShortDate(ppmp.permanent_delete_at)}
                                                </div>
                                            </td>
                                            <td className="p-3.5 align-top text-right whitespace-nowrap">
                                                <div className="inline-flex items-center justify-end gap-1.5">
                                                    <button
                                                        type="button"
                                                        onClick={() => setRestoreTarget(ppmp)}
                                                        className="inline-flex items-center gap-1 px-2.5 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-md text-xs font-bold shadow-2xs transition cursor-pointer"
                                                        title="Restore this PPMP back to the active list"
                                                    >
                                                        <RotateCcw className="w-3.5 h-3.5" />
                                                        Restore
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() => setForceDeleteTarget(ppmp)}
                                                        className="inline-flex items-center gap-1 px-2.5 py-1.5 bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white border border-rose-200 hover:border-rose-600 rounded-md text-xs font-bold transition cursor-pointer"
                                                        title="Permanently delete this PPMP immediately"
                                                    >
                                                        <Trash2 className="w-3.5 h-3.5" />
                                                        Delete Permanently
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    );
                                })
                            )}
                        </tbody>
                    </table>
                </div>
            </div>

            {/* Restore Confirmation Modal */}
            {restoreTarget && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-[1px] p-4">
                    <div className="bg-white rounded-2xl border border-slate-200 shadow-2xl max-w-md w-full overflow-hidden">
                        <div className="px-5 py-4 bg-emerald-50 border-b border-emerald-200 flex items-center justify-between">
                            <div className="flex items-center gap-2 text-emerald-900 font-extrabold text-sm">
                                <RotateCcw className="w-4 h-4 text-emerald-600" />
                                <span>Restore PPMP from Recycle Bin</span>
                            </div>
                            <button
                                type="button"
                                onClick={() => !restoring && setRestoreTarget(null)}
                                className="p-1 text-emerald-700 hover:bg-emerald-100 rounded-lg cursor-pointer"
                            >
                                <X className="w-4 h-4" />
                            </button>
                        </div>
                        <div className="p-5 space-y-3 text-xs text-slate-700">
                            <p>
                                Are you sure you want to restore this PPMP back to the active <strong>PPMP Management List</strong>?
                            </p>
                            <div className="p-3 bg-slate-50 rounded-xl border border-slate-200 space-y-1">
                                <div className="font-mono font-bold text-blue-800">
                                    {restoreTarget.tracking_number || `PPMP #${restoreTarget.ppmp_number || restoreTarget.id}`}
                                </div>
                                <div className="font-bold text-slate-900">{restoreTarget.title}</div>
                                <div className="text-[11px] text-slate-500">
                                    {restoreTarget.office?.name || restoreTarget.implementing_unit || '—'} &bull;{' '}
                                    {formatCurrency(parseFloat(restoreTarget.total_budget) || 0)}
                                </div>
                            </div>
                        </div>
                        <div className="px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex items-center justify-end gap-2">
                            <button
                                type="button"
                                disabled={restoring}
                                onClick={() => setRestoreTarget(null)}
                                className="px-3.5 py-2 bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 rounded-lg text-xs font-bold cursor-pointer disabled:opacity-50"
                            >
                                Cancel
                            </button>
                            <button
                                type="button"
                                disabled={restoring}
                                onClick={handleConfirmRestore}
                                className="inline-flex items-center gap-1.5 px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-xs font-bold shadow-xs cursor-pointer disabled:opacity-50"
                            >
                                {restoring ? <Loader2 className="w-3.5 h-3.5 animate-spin" /> : <RotateCcw className="w-3.5 h-3.5" />}
                                {restoring ? 'Restoring...' : 'Confirm Restore'}
                            </button>
                        </div>
                    </div>
                </div>
            )}

            {/* Permanent Delete Confirmation Modal */}
            {forceDeleteTarget && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-[1px] p-4">
                    <div className="bg-white rounded-2xl border border-rose-200 shadow-2xl max-w-md w-full overflow-hidden">
                        <div className="px-5 py-4 bg-rose-50 border-b border-rose-200 flex items-center justify-between">
                            <div className="flex items-center gap-2 text-rose-900 font-extrabold text-sm">
                                <AlertTriangle className="w-4 h-4 text-rose-600" />
                                <span>Permanently Delete PPMP</span>
                            </div>
                            <button
                                type="button"
                                onClick={() => !forceDeleting && setForceDeleteTarget(null)}
                                className="p-1 text-rose-700 hover:bg-rose-100 rounded-lg cursor-pointer"
                            >
                                <X className="w-4 h-4" />
                            </button>
                        </div>
                        <div className="p-5 space-y-3 text-xs text-slate-700">
                            <p className="text-rose-800 font-semibold">
                                Warning: This action is permanent and cannot be undone. All items, attachments, and workflow records for this PPMP will be permanently erased.
                            </p>
                            <div className="p-3 bg-slate-50 rounded-xl border border-slate-200 space-y-1">
                                <div className="font-mono font-bold text-blue-800">
                                    {forceDeleteTarget.tracking_number || `PPMP #${forceDeleteTarget.ppmp_number || forceDeleteTarget.id}`}
                                </div>
                                <div className="font-bold text-slate-900">{forceDeleteTarget.title}</div>
                                <div className="text-[11px] text-slate-500">
                                    {forceDeleteTarget.office?.name || forceDeleteTarget.implementing_unit || '—'} &bull;{' '}
                                    {formatCurrency(parseFloat(forceDeleteTarget.total_budget) || 0)}
                                </div>
                            </div>
                        </div>
                        <div className="px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex items-center justify-end gap-2">
                            <button
                                type="button"
                                disabled={forceDeleting}
                                onClick={() => setForceDeleteTarget(null)}
                                className="px-3.5 py-2 bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 rounded-lg text-xs font-bold cursor-pointer disabled:opacity-50"
                            >
                                Cancel
                            </button>
                            <button
                                type="button"
                                disabled={forceDeleting}
                                onClick={handleConfirmForceDelete}
                                className="inline-flex items-center gap-1.5 px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-lg text-xs font-bold shadow-xs cursor-pointer disabled:opacity-50"
                            >
                                {forceDeleting ? <Loader2 className="w-3.5 h-3.5 animate-spin" /> : <Trash2 className="w-3.5 h-3.5" />}
                                {forceDeleting ? 'Deleting...' : 'Delete Permanently'}
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
};

export default PPMPRecycleBinPage;
