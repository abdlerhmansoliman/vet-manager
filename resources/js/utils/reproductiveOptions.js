export const CYCLE_TYPES = [
    { value: 'breeding_tracking', label: 'Breeding & Follicle Tracking' },
    { value: 'pregnancy_check', label: 'Pregnancy Check' },
    { value: 'postpartum_infertility', label: 'Postpartum / Infertility' },
    { value: 'embryo_transfer', label: 'Embryo Transfer' },
];

export const CASE_STATUSES = [
    { value: 'monitoring', label: 'Monitoring' },
    { value: 'inseminated', label: 'Inseminated' },
    { value: 'pregnant', label: 'Pregnant' },
    { value: 'empty', label: 'Empty / Open' },
    { value: 'delivered', label: 'Delivered' },
    { value: 'closed', label: 'Closed' },
    { value: 'cancelled', label: 'Cancelled' },
];

export const BREEDING_METHODS = [
    { value: 'natural', label: 'Natural' },
    { value: 'fresh_ai', label: 'Fresh AI' },
    { value: 'cooled_ai', label: 'Cooled AI' },
    { value: 'frozen_ai', label: 'Frozen AI' },
    { value: 'embryo_transfer', label: 'Embryo Transfer' },
];

export const PREGNANCY_CHECKS = [
    { value: 'pregnant', label: 'Pregnant' },
    { value: 'non_pregnant', label: 'Non-Pregnant' },
];

export const UTERINE_EDEMA_GRADES = [
    { value: '0', label: '0' },
    { value: '1', label: '1' },
    { value: '2', label: '2' },
    { value: '3', label: '3' },
    { value: 'hyper_edema', label: 'Hyper-edema' },
];

export const CERVIX_STATES = [
    { value: 'closed', label: 'Closed' },
    { value: 'semi_closed', label: 'Semi-Closed' },
    { value: 'open', label: 'Open' },
    { value: 'semi_open', label: 'Semi-open' },
    { value: 'rigid', label: 'Rigid' },
    { value: 'relaxed', label: 'Relaxed' },
];

export const UTERINE_TONES = [
    { value: 'fair', label: 'Fair' },
    { value: 'good', label: 'Good' },
    { value: 'poor', label: 'Poor' },
];

export const INSEMINATION_ADVICE_OPTIONS = [
    { value: 'as_soon_as_possible', label: 'As soon as possible' },
    { value: 'tonight', label: 'Tonight' },
    { value: 'tomorrow_morning', label: 'Tomorrow morning' },
    { value: 'tomorrow_evening', label: 'Tomorrow evening' },
    { value: 'day_after_tomorrow_morning', label: 'The day after tomorrow (morning)' },
    { value: 'day_after_tomorrow_evening', label: 'The day after tomorrow (evening)' },
    { value: '3_days_later', label: '3 days later' },
    { value: '4_days_later', label: '4 days later' },
];

export const OVARY_QUICK_CHIPS = [
    'CL',
    'Ovulated',
    '25mm',
    '30mm',
    '35mm',
    '40mm',
    '45mm',
    '50mm',
    'Cyst',
    'NSF',
];

export function labelFor(options, value) {
    if (!value) {
        return '—';
    }
    const found = options.find((item) => item.value === value);
    return found ? found.label : String(value);
}
