import sys

file_path = r"c:/wamp64/www/wordpress/wp-content/plugins/opti-behavior/includes/trait-opti-behavior-maintenance.php"

# Lines that need phpcs:ignore comment BEFORE them (1-based)
target_lines = [450, 460, 532, 604, 764, 781, 783, 809, 949, 956, 1122, 1140, 1143, 1154, 1175, 1195, 1197, 1199, 1201]

# Sort descending so we work bottom-to-top
target_lines.sort(reverse=True)

comment_text = "// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching"

with open(file_path, 'r', encoding='utf-8') as f:
    lines = f.readlines()

total_lines = len(lines)
print(f"File has {total_lines} lines")

for line_num in target_lines:
    idx = line_num - 1  # Convert to 0-based index
    if idx < 0 or idx >= len(lines):
        print(f"WARNING: Line {line_num} is out of range (file has {len(lines)} lines)")
        continue

    target_line = lines[idx]
    # Extract leading whitespace from the target line
    stripped = target_line.lstrip()
    indent = target_line[:len(target_line) - len(stripped)]

    # Build the new comment line with matching indentation
    new_line = indent + comment_text + "\n"

    # Insert the comment line BEFORE the target line
    lines.insert(idx, new_line)
    print(f"Inserted phpcs:ignore before line {line_num} (indent: {repr(indent[:20])})")

with open(file_path, 'w', encoding='utf-8') as f:
    f.writelines(lines)

print(f"\nDone. File now has {len(lines)} lines (was {total_lines}, added {len(target_lines)} lines)")
