/* Penerjemah sisi JavaScript: T('English text', {n: 3}) -> teks Indonesia bila ada di window.I18N. */
window.T = function (text, vars) {
    var s = (window.I18N && window.I18N[text]) || text;
    if (vars) Object.keys(vars).forEach(function (k) { s = s.split('{' + k + '}').join(vars[k]); });
    return s;
};
