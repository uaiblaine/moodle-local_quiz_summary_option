s/if \(\$value !== option::SHOW && \$value !== option::HIDE\) \{\s*return \$moduleinfo;\s*\}//;
s/\$value === option::SHOW\)/\$value !== option::HIDE)/;
