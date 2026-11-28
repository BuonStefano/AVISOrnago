function escape(input) {
    // Handle null or undefined safely
    if (input === null || input === undefined) return ''; 
    return String(input)
        .replace(/\\/g, '\\\\') // Note: Escape backslashes FIRST!
        .replace(/'/g, "''")
        .replace(/"/g, '""')
        .replace(/\0/g, '\\0')
        .replace(/\n/g, '\\n')
        .replace(/\r/g, '\\r')
        .replace(/\x1a/g, '\\Z');
}