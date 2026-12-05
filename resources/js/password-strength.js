// Four bars: length of 8, length of 12, mixed case, and a digit or symbol.
export default () => ({
    password: '',

    get score() {
        const value = this.password;
        if (!value) return 0;

        return [
            value.length >= 8,
            value.length >= 12,
            /[a-z]/.test(value) && /[A-Z]/.test(value),
            /[\d\W]/.test(value),
        ].filter(Boolean).length;
    },

    get label() {
        return ['Use at least 8 characters', 'Weak', 'Fair', 'Good', 'Strong'][this.score];
    },
});
