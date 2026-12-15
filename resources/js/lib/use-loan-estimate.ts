import { useHttp } from '@inertiajs/react';
import { type SubmitEvent, useEffect, useReducer, useRef } from 'react';
import { estimateState, type Estimate } from '@/lib/estimate-state';

type RepaymentType = 'payroll' | 'direct';

type EstimateForm = {
    repayment_type: RepaymentType;
    amount: string;
    tenure_months: string;
    payday: string;
    repayment_date: string;
};

// The comparison and the form share one repayment method and one request lifecycle.
export function useLoanEstimate() {
    const [state, dispatch] = useReducer(estimateState, { status: 'idle' });
    const sequence = useRef(0);
    const panel = useRef<HTMLFormElement>(null);
    const form = useHttp<EstimateForm, Estimate>({
        repayment_type: 'payroll',
        amount: '',
        tenure_months: '1',
        payday: '',
        repayment_date: '',
    });

    const errors = state.status === 'invalid' ? state.errors : {};
    const estimate = state.status === 'success' ? state.estimate : null;

    useEffect(() => {
        if (state.status === 'invalid') panel.current?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus();
    }, [state]);

    function edit<K extends keyof EstimateForm>(field: K, value: EstimateForm[K]) {
        if (value === form.data[field]) return;
        dispatch({ type: 'edit' });
        if (state.status === 'pending') form.cancel();
        form.setData((data) => ({ ...data, [field]: value }));
    }

    function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        if (state.status === 'pending') return;

        const request = ++sequence.current;
        dispatch({ type: 'submit', request });
        void form
            .post(route('salary-advances.estimate'), {
                onSuccess: (quote) => {
                    dispatch({ type: 'finish', request, feedback: { status: 'success', estimate: quote } });
                },
                onError: (messages) => {
                    dispatch({ type: 'finish', request, feedback: { status: 'invalid', errors: messages } });
                },
            })
            .catch(() => {
                dispatch({ type: 'finish', request, feedback: { status: 'failed' } });
            });
    }

    return { data: form.data, edit, submit, panel, errors, estimate, status: state.status };
}
