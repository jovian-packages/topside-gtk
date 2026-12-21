<?php

// Each file runs in a separate process because GTK initialization is process-wide.
pest()->in('Unit', 'Feature');
