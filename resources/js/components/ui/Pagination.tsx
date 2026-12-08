import { forwardRef } from 'react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/Button';
import { cn } from '@/lib/cn';

type PaginationProps = {
    currentPage: number;
    lastPage: number;
    onPageChange: (page: number) => void;
    className?: string;
};

export const Pagination = forwardRef<HTMLDivElement, PaginationProps>(
    function Pagination({ currentPage, lastPage, onPageChange, className }, ref) {
        return (
            <nav
                ref={ref}
                className={cn('flex items-center gap-1', className)}
                aria-label="Pagination"
            >
                <Button
                    variant="ghost"
                    size="sm"
                    disabled={currentPage === 1}
                    onClick={() => onPageChange(currentPage - 1)}
                >
                    <ChevronLeft className="h-4 w-4" />
                </Button>

                {Array.from({ length: lastPage }, (_, i) => i + 1).map((page) => (
                    <Button
                        key={page}
                        variant={page === currentPage ? 'primary' : 'ghost'}
                        size="sm"
                        onClick={() => onPageChange(page)}
                        className="h-9 w-9"
                    >
                        {page}
                    </Button>
                ))}

                <Button
                    variant="ghost"
                    size="sm"
                    disabled={currentPage === lastPage}
                    onClick={() => onPageChange(currentPage + 1)}
                >
                    <ChevronRight className="h-4 w-4" />
                </Button>
            </nav>
        );
    },
);

Pagination.displayName = 'Pagination';
