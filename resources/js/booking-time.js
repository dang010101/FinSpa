export const BUFFER_MINUTES = 0;

// Exact reservation length: no hidden rounding between services.
export function bookingMinutes(durations) {
    const treatment = durations.reduce((total, minutes) => total + minutes, 0);
    return { treatment, reserved: treatment + durations.length * BUFFER_MINUTES };
}
