
class OnlyPdfs extends \Statamic\Query\Scopes\Scope
{
    public function apply($query, $values)
    {
        $query->where('extension', 'pdf');
    }
}
